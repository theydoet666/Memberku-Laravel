<?php

namespace App\Domain\Tenant;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Platform\SubscriptionUsageService;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Models\BusinessUser;
use App\Models\User;
use App\Notifications\BusinessInvitationNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BusinessInvitationService
{
    public const EXPIRY_DAYS = 7;

    public function __construct(
        private ActivityLogger $logger,
        private SubscriptionUsageService $subscriptionUsage,
    ) {}

    /**
     * Invite an existing account to a business and send a one-time token link.
     *
     * The raw token is never stored; only its SHA-256 hash is persisted.
     */
    public function invite(Business $business, User $actor, string $email, BusinessRole $role): BusinessInvitation
    {
        $this->ensureBusinessIsActive($business);

        Gate::forUser($actor)->authorize('manageStaff', $business);

        if ($role === BusinessRole::Owner) {
            throw ValidationException::withMessages([
                'role' => 'Owner tidak dapat diundang; usaha hanya memiliki satu owner.',
            ]);
        }

        $email = Str::lower(trim($email));

        $invitee = User::query()->where('email', $email)->first();

        if ($invitee === null) {
            throw ValidationException::withMessages([
                'email' => 'Akun dengan email tersebut belum terdaftar di MEMBERKU.',
            ]);
        }

        if ($invitee->isBlocked()) {
            throw ValidationException::withMessages([
                'email' => 'Akun tersebut sedang diblokir dan tidak dapat diundang.',
            ]);
        }

        if ($invitee->getKey() === $business->businessUsers()
            ->where('role', BusinessRole::Owner->value)
            ->value('user_id')) {
            throw ValidationException::withMessages([
                'email' => 'Akun tersebut sudah menjadi owner usaha ini.',
            ]);
        }

        $membership = BusinessUser::query()
            ->where('business_id', $business->getKey())
            ->where('user_id', $invitee->getKey())
            ->first();

        if ($membership !== null && $membership->status === BusinessUserStatus::Active) {
            throw ValidationException::withMessages([
                'email' => 'Akun tersebut sudah menjadi bagian aktif dari usaha ini.',
            ]);
        }

        [$invitation, $token] = DB::transaction(function () use ($business, $actor, $email, $role, $invitee, $membership): array {
            if ($membership === null || $membership->status !== BusinessUserStatus::Invited) {
                $this->subscriptionUsage->assertCanAddStaff($business);
            }

            // Invalidate older pending invitations for the same business/email.
            BusinessInvitation::query()
                ->where('business_id', $business->getKey())
                ->where('email', $email)
                ->whereNull('accepted_at')
                ->whereNull('declined_at')
                ->whereNull('cancelled_at')
                ->update(['expires_at' => now()]);

            $token = Str::random(64);

            $invitation = BusinessInvitation::create([
                'business_id' => $business->getKey(),
                'email' => $email,
                'role' => $role->value,
                'token_hash' => $this->hashToken($token),
                'invited_by' => $actor->getKey(),
                'expires_at' => now()->addDays(self::EXPIRY_DAYS),
            ]);

            if ($membership === null) {
                $membership = BusinessUser::create([
                    'business_id' => $business->getKey(),
                    'user_id' => $invitee->getKey(),
                    'role' => $role->value,
                    'status' => BusinessUserStatus::Invited->value,
                    'invited_by' => $actor->getKey(),
                    'joined_at' => null,
                ]);
            } else {
                $membership->forceFill([
                    'role' => $role->value,
                    'status' => BusinessUserStatus::Invited->value,
                    'invited_by' => $actor->getKey(),
                    'joined_at' => null,
                ])->save();
            }

            $this->logger->log('business_user.invited', $actor, $business, $membership, [
                'role' => $role->value,
                'invitation_id' => $invitation->getKey(),
                'invitee_user_id' => $invitee->getKey(),
                'expires_at' => $invitation->expires_at->toIso8601String(),
            ]);

            return [$invitation, $token];
        });

        $invitee->notify(new BusinessInvitationNotification($invitation, $token));

        return $invitation;
    }

    /**
     * Accept an invitation for the authenticated account.
     */
    public function accept(string $token, User $invitee): BusinessUser
    {
        return DB::transaction(function () use ($token, $invitee): BusinessUser {
            $invitation = $this->requireInvitation($token);

            if (! $invitation->isPending()) {
                throw ValidationException::withMessages([
                    'invitation' => 'Undangan sudah tidak berlaku.',
                ]);
            }

            if (! $invitation->isFor($invitee)) {
                throw new AuthorizationException('Undangan ini ditujukan untuk akun lain.');
            }

            $business = $invitation->business;

            if ($business === null || ! $business->isActive()) {
                throw ValidationException::withMessages([
                    'invitation' => 'Usaha tidak dalam status aktif.',
                ]);
            }

            $membership = BusinessUser::query()
                ->where('business_id', $business->getKey())
                ->where('user_id', $invitee->getKey())
                ->first();

            if ($membership === null) {
                $membership = new BusinessUser([
                    'business_id' => $business->getKey(),
                    'user_id' => $invitee->getKey(),
                ]);
            }

            if ($membership->exists && $membership->status === BusinessUserStatus::Active) {
                throw ValidationException::withMessages([
                    'invitation' => 'Akun Anda sudah menjadi bagian aktif dari usaha ini.',
                ]);
            }

            $membership->forceFill([
                'role' => $invitation->role->value,
                'status' => BusinessUserStatus::Active->value,
                'invited_by' => $invitation->invited_by,
                'joined_at' => $membership->joined_at ?? now(),
            ])->save();

            $invitation->forceFill([
                'accepted_at' => now(),
                'token_hash' => $this->hashToken(Str::random(64)),
            ])->save();

            $this->logger->log('business_user.invitation_accepted', $invitee, $business, $membership, [
                'invitation_id' => $invitation->getKey(),
                'role' => $invitation->role->value,
            ]);

            return $membership;
        });
    }

    /**
     * Decline an invitation for the authenticated account.
     */
    public function decline(string $token, User $invitee): void
    {
        DB::transaction(function () use ($token, $invitee): void {
            $invitation = $this->requireInvitation($token);

            if (! $invitation->isPending()) {
                throw ValidationException::withMessages([
                    'invitation' => 'Undangan sudah tidak berlaku.',
                ]);
            }

            if (! $invitation->isFor($invitee)) {
                throw new AuthorizationException('Undangan ini ditujukan untuk akun lain.');
            }

            $invitation->forceFill([
                'declined_at' => now(),
                'token_hash' => $this->hashToken(Str::random(64)),
            ])->save();

            $membership = BusinessUser::query()
                ->where('business_id', $invitation->business_id)
                ->where('user_id', $invitee->getKey())
                ->where('status', BusinessUserStatus::Invited->value)
                ->first();

            if ($membership !== null) {
                $membership->delete();
            }

            $this->logger->log('business_user.invitation_declined', $invitee, $invitation->business, $membership, [
                'invitation_id' => $invitation->getKey(),
            ]);
        });
    }

    /**
     * Cancel a pending invitation. Only staff managers may do this.
     */
    public function cancel(Business $business, BusinessInvitation $invitation, User $actor): void
    {
        $this->ensureInvitationBelongsToBusiness($business, $invitation);

        Gate::forUser($actor)->authorize('manageStaff', $business);

        if (! $invitation->isPending()) {
            throw ValidationException::withMessages([
                'invitation' => 'Undangan sudah tidak berlaku.',
            ]);
        }

        $invitation->forceFill([
            'cancelled_at' => now(),
            'token_hash' => $this->hashToken(Str::random(64)),
        ])->save();

        $invitee = User::query()->where('email', $invitation->email)->first();

        if ($invitee !== null) {
            BusinessUser::query()
                ->where('business_id', $business->getKey())
                ->where('user_id', $invitee->getKey())
                ->where('status', BusinessUserStatus::Invited->value)
                ->delete();
        }

        $this->logger->log('business_user.invitation_cancelled', $actor, $business, $invitation, [
            'email' => $invitation->email,
            'role' => $invitation->role->value,
        ]);
    }

    /**
     * Rotate the token and resend the invitation email.
     *
     * @return array{invitation: BusinessInvitation, token: string}
     */
    public function resend(Business $business, BusinessInvitation $invitation, User $actor): array
    {
        $this->ensureBusinessIsActive($business);
        $this->ensureInvitationBelongsToBusiness($business, $invitation);

        Gate::forUser($actor)->authorize('manageStaff', $business);

        if (! $invitation->isUsable()) {
            throw ValidationException::withMessages([
                'invitation' => 'Undangan yang sudah diterima atau ditolak tidak dapat dikirim ulang.',
            ]);
        }

        $token = Str::random(64);

        $invitation->forceFill([
            'token_hash' => $this->hashToken($token),
            'expires_at' => now()->addDays(self::EXPIRY_DAYS),
        ])->save();

        $invitee = User::query()->where('email', $invitation->email)->first();

        if ($invitee !== null) {
            $invitee->notify(new BusinessInvitationNotification($invitation, $token));
        }

        $this->logger->log('business_user.invitation_resent', $actor, $business, $invitation, [
            'email' => $invitation->email,
            'role' => $invitation->role->value,
            'expires_at' => $invitation->expires_at->toIso8601String(),
        ]);

        return ['invitation' => $invitation->refresh(), 'token' => $token];
    }

    /**
     * Look up an invitation by its raw token.
     */
    public function findByToken(string $token): ?BusinessInvitation
    {
        return BusinessInvitation::query()
            ->where('token_hash', $this->hashToken($token))
            ->first();
    }

    public function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Invalidate every pending invitation for a user inside a business.
     */
    public function cancelPendingFor(Business $business, int $userId): void
    {
        $email = User::query()->whereKey($userId)->value('email');

        if ($email === null) {
            return;
        }

        $email = Str::lower($email);

        BusinessInvitation::query()
            ->where('business_id', $business->getKey())
            ->where('email', $email)
            ->whereNull('accepted_at')
            ->whereNull('declined_at')
            ->whereNull('cancelled_at')
            ->get()
            ->each(function (BusinessInvitation $invitation): void {
                $invitation->forceFill([
                    'cancelled_at' => now(),
                    'token_hash' => $this->hashToken(Str::random(64)),
                ])->save();
            });
    }

    private function requireInvitation(string $token): BusinessInvitation
    {
        $invitation = $this->findByToken($token);

        if ($invitation === null) {
            throw ValidationException::withMessages([
                'invitation' => 'Undangan tidak ditemukan atau sudah digunakan.',
            ]);
        }

        return $invitation;
    }

    private function ensureInvitationBelongsToBusiness(Business $business, BusinessInvitation $invitation): void
    {
        if ($invitation->business_id !== $business->getKey()) {
            throw ValidationException::withMessages([
                'invitation' => 'Undangan bukan milik usaha ini.',
            ]);
        }
    }

    private function ensureBusinessIsActive(Business $business): void
    {
        if (! $business->isActive()) {
            throw ValidationException::withMessages([
                'business' => 'Usaha tidak dalam status aktif.',
            ]);
        }
    }
}
