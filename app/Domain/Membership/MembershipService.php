<?php

namespace App\Domain\Membership;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Membership\Enums\MembershipSource;
use App\Domain\Membership\Enums\MembershipStatus;
use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Notifications\NotificationService;
use App\Domain\Platform\SubscriptionUsageService;
use App\Models\Business;
use App\Models\Membership;
use App\Models\MembershipCard;
use App\Models\MembershipStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MembershipService
{
    public function __construct(
        private ActivityLogger $logger,
        private NotificationService $notifications,
        private SubscriptionUsageService $subscriptionUsage,
    ) {}

    /**
     * Join a customer to an active business. The operation is idempotent: a
     * second request returns the existing membership and never creates a
     * duplicate row or member number.
     */
    public function join(
        Business $business,
        User $customer,
        MembershipSource $source = MembershipSource::SelfSignup,
        ?User $actor = null,
    ): Membership {
        $this->ensureBusinessCanAcceptMembers($business);

        if ($customer->isBlocked()) {
            throw ValidationException::withMessages([
                'customer' => 'Akun customer sedang diblokir.',
            ]);
        }

        $membership = DB::transaction(function () use ($business, $customer, $source, $actor): Membership {
            // Serialize member number generation per tenant without a global lock.
            $lockedBusiness = Business::query()
                ->whereKey($business->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $existing = Membership::query()
                ->where('business_id', $lockedBusiness->getKey())
                ->where('customer_id', $customer->getKey())
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $this->subscriptionUsage->assertCanAddMember($lockedBusiness);

            $memberNumber = $this->nextMemberNumber($lockedBusiness);

            $membership = Membership::create([
                'business_id' => $lockedBusiness->getKey(),
                'customer_id' => $customer->getKey(),
                'member_number' => $memberNumber,
                'status' => MembershipStatus::Active->value,
                'source' => $source->value,
                'joined_at' => now(),
                'created_by' => $actor?->getKey(),
            ]);

            MembershipStatusHistory::create([
                'business_id' => $lockedBusiness->getKey(),
                'membership_id' => $membership->getKey(),
                'from_status' => null,
                'to_status' => MembershipStatus::Active->value,
                'reason' => 'join',
                'changed_by' => $actor?->getKey() ?? $customer->getKey(),
            ]);

            $card = $this->issueCard($membership);

            $this->logger->log('membership.joined', $actor ?? $customer, $lockedBusiness, $membership, [
                'source' => $source->value,
                'member_number' => $membership->member_number,
                'card_id' => $card->getKey(),
            ]);

            return $membership;
        });

        return $membership->refresh();
    }

    /**
     * Register an existing account on behalf of staff. The exact email/phone
     * match never returns profile data for accounts outside this tenant.
     */
    public function joinByStaff(Business $business, User $actor, string $identifier): Membership
    {
        Gate::forUser($actor)->authorize('manageMemberships', $business);

        $identifier = trim($identifier);

        if ($identifier === '') {
            throw ValidationException::withMessages([
                'identifier' => 'Masukkan email atau nomor HP customer.',
            ]);
        }

        $customer = filter_var($identifier, FILTER_VALIDATE_EMAIL)
            ? User::query()->where('email', Str::lower($identifier))->first()
            : User::query()->where('phone', $identifier)->first();

        if ($customer === null) {
            throw ValidationException::withMessages([
                'identifier' => 'Akun belum terdaftar. Minta customer mendaftar melalui tautan join usaha.',
            ]);
        }

        return $this->join($business, $customer, MembershipSource::Staff, $actor);
    }

    /**
     * Change membership status with an allowed transition and an audit trail.
     */
    public function changeStatus(
        Business $business,
        Membership $membership,
        MembershipStatus $target,
        User $actor,
        ?string $reason = null,
    ): Membership {
        $this->ensureMembershipBelongsToBusiness($business, $membership);

        Gate::forUser($actor)->authorize('manage', $membership);

        $reason = $reason !== null ? trim($reason) : null;

        if ($membership->status === $target) {
            return $membership;
        }

        if (! $membership->status->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => 'Status tidak dapat diubah dari '.$membership->status->label().' ke '.$target->label().'.',
            ]);
        }

        if ($target->requiresReason() && ($reason === null || $reason === '')) {
            throw ValidationException::withMessages([
                'reason' => 'Alasan wajib diisi untuk status '.$target->label().'.',
            ]);
        }

        $updated = DB::transaction(function () use ($business, $membership, $target, $actor, $reason): Membership {
            $locked = Membership::query()->whereKey($membership->getKey())->lockForUpdate()->firstOrFail();
            $previous = $locked->status;

            $locked->forceFill([
                'status' => $target->value,
                'notes' => $reason ?? $locked->notes,
            ])->save();

            MembershipStatusHistory::create([
                'business_id' => $business->getKey(),
                'membership_id' => $locked->getKey(),
                'from_status' => $previous->value,
                'to_status' => $target->value,
                'reason' => $reason,
                'changed_by' => $actor->getKey(),
            ]);

            $this->logger->log('membership.status_changed', $actor, $business, $locked, [
                'from' => $previous->value,
                'to' => $target->value,
                'reason' => $reason,
            ]);

            return $locked->refresh();
        });

        $this->notifyStatusChanged($updated, $business, $target);

        return $updated;
    }

    private function notifyStatusChanged(Membership $membership, Business $business, MembershipStatus $target): void
    {
        $customer = $membership->customer;

        if ($customer === null) {
            return;
        }

        $this->notifications->dispatch(
            $customer,
            NotificationType::MembershipStatusChanged,
            'Status keanggotaan diperbarui',
            'Status keanggotaan Anda di '.($business->name ?? 'usaha').' kini '.$target->label().'.',
            $business,
            [
                'member_number' => $membership->member_number,
                'status' => $target->value,
            ],
        );
    }

    /**
     * Look up a membership by its opaque identity code. The lookup is always
     * scoped to the active tenant.
     */
    public function findByIdentityCode(Business $business, string $code): ?Membership
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        $card = MembershipCard::query()
            ->where('business_id', $business->getKey())
            ->where('public_code_hash', hash('sha256', $code))
            ->whereNull('revoked_at')
            ->with(['membership.customer', 'membership.business'])
            ->first();

        if ($card === null || $card->membership === null) {
            return null;
        }

        return $card->membership->business_id === $business->getKey()
            ? $card->membership
            : null;
    }

    /**
     * Expire active memberships whose validity date has passed.
     */
    public function expireDue(): int
    {
        $expired = 0;

        Membership::query()
            ->where('status', MembershipStatus::Active->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($memberships) use (&$expired): void {
                foreach ($memberships as $membership) {
                    $affected = null;

                    DB::transaction(function () use ($membership, &$affected): void {
                        $locked = Membership::query()->whereKey($membership->getKey())->lockForUpdate()->first();

                        if ($locked === null || $locked->status !== MembershipStatus::Active) {
                            return;
                        }

                        $locked->forceFill(['status' => MembershipStatus::Expired->value])->save();

                        MembershipStatusHistory::create([
                            'business_id' => $locked->business_id,
                            'membership_id' => $locked->getKey(),
                            'from_status' => MembershipStatus::Active->value,
                            'to_status' => MembershipStatus::Expired->value,
                            'reason' => 'Tanggal berlaku berakhir',
                            'changed_by' => null,
                        ]);

                        $this->logger->log('membership.status_changed', null, $locked->business, $locked, [
                            'from' => MembershipStatus::Active->value,
                            'to' => MembershipStatus::Expired->value,
                            'reason' => 'Tanggal berlaku berakhir',
                        ]);

                        $affected = $locked;
                    });

                    if ($affected !== null) {
                        $this->notifyStatusChanged($affected, $affected->business, MembershipStatus::Expired);
                    }

                    $expired++;
                }
            });

        return $expired;
    }

    public function issueCard(Membership $membership): MembershipCard
    {
        $existing = $membership->card()->first();

        // One stable card per membership. Revocation (a future concern) marks a
        // card unusable rather than triggering a new row, which would violate
        // the unique membership_id constraint.
        if ($existing !== null) {
            return $existing;
        }

        $code = $this->newCardCode();

        return MembershipCard::create([
            'business_id' => $membership->business_id,
            'membership_id' => $membership->getKey(),
            'public_code' => $code,
            'public_code_hash' => hash('sha256', $code),
            'issued_at' => now(),
        ]);
    }

    /**
     * @throws ValidationException
     */
    private function ensureBusinessCanAcceptMembers(Business $business): void
    {
        if (! $business->isActive()) {
            throw ValidationException::withMessages([
                'business' => 'Usaha belum aktif dan belum dapat menerima member.',
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function ensureMembershipBelongsToBusiness(Business $business, Membership $membership): void
    {
        if ((int) $membership->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'membership' => 'Membership bukan milik usaha ini.',
            ]);
        }
    }

    private function nextMemberNumber(Business $business): string
    {
        do {
            $sequence = (int) $business->member_number_sequence + 1;

            $business->forceFill(['member_number_sequence' => $sequence])->save();

            $number = str_pad((string) $sequence, max(1, (int) $business->member_number_padding), '0', STR_PAD_LEFT);

            $candidate = str_replace(
                ['{prefix}', '{number}'],
                [$business->member_number_prefix, $number],
                $business->member_number_format,
            );

            $candidate = Str::limit(trim($candidate), 100, '');
        } while (Membership::query()
            ->where('business_id', $business->getKey())
            ->where('member_number', $candidate)
            ->exists());

        return $candidate;
    }

    private function newCardCode(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
