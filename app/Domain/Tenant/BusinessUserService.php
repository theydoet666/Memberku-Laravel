<?php

namespace App\Domain\Tenant;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Platform\SubscriptionUsageService;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BusinessUserService
{
    public function __construct(
        private ActivityLogger $logger,
        private BusinessInvitationService $invitations,
        private SubscriptionUsageService $subscriptionUsage,
    ) {}

    /**
     * Invite an existing account to a business.
     *
     * Delegates the token/email flow to BusinessInvitationService and returns
     * the invited membership for backwards compatibility.
     */
    public function invite(
        Business $business,
        User $actor,
        string $email,
        BusinessRole $role,
    ): BusinessUser {
        $this->invitations->invite($business, $actor, $email, $role);

        $invitee = User::query()
            ->where('email', Str::lower(trim($email)))
            ->firstOrFail();

        return BusinessUser::query()
            ->where('business_id', $business->getKey())
            ->where('user_id', $invitee->getKey())
            ->firstOrFail();
    }

    public function changeRole(
        Business $business,
        BusinessUser $membership,
        BusinessRole $role,
        User $actor,
    ): BusinessUser {
        $this->ensureBusinessIsActive($business);

        Gate::forUser($actor)->authorize('update', $membership);

        if ($membership->business_id !== $business->getKey()) {
            throw ValidationException::withMessages([
                'membership' => 'Membership tidak berasal dari usaha aktif.',
            ]);
        }

        if ($role === BusinessRole::Owner) {
            throw ValidationException::withMessages([
                'role' => 'Kepemilikan usaha tidak dapat dipindahkan melalui endpoint role.',
            ]);
        }

        $previousRole = $membership->role;

        $membership->forceFill(['role' => $role->value])->save();

        $this->logger->log('business_user.role_changed', $actor, $business, $membership, [
            'from' => $previousRole->value,
            'to' => $role->value,
        ]);

        return $membership;
    }

    public function deactivate(Business $business, BusinessUser $membership, User $actor): BusinessUser
    {
        $this->ensureBusinessIsActive($business);

        Gate::forUser($actor)->authorize('update', $membership);

        if ($membership->business_id !== $business->getKey()) {
            throw ValidationException::withMessages([
                'membership' => 'Membership tidak berasal dari usaha aktif.',
            ]);
        }

        $membership->forceFill([
            'status' => BusinessUserStatus::Inactive->value,
        ])->save();

        $this->invitations->cancelPendingFor($business, $membership->user_id);

        $this->logger->log('business_user.deactivated', $actor, $business, $membership, [
            'role' => $membership->role->value,
        ]);

        return $membership;
    }

    /**
     * Restore tenant access for a previously deactivated staff member.
     */
    public function reactivate(Business $business, BusinessUser $membership, User $actor): BusinessUser
    {
        $this->ensureBusinessIsActive($business);

        Gate::forUser($actor)->authorize('update', $membership);

        if ($membership->business_id !== $business->getKey()) {
            throw ValidationException::withMessages([
                'membership' => 'Membership tidak berasal dari usaha aktif.',
            ]);
        }

        if ($membership->status === BusinessUserStatus::Active) {
            return $membership;
        }

        return DB::transaction(function () use ($business, $membership, $actor): BusinessUser {
            $this->subscriptionUsage->assertCanAddStaff($business);

            $membership->forceFill([
                'status' => BusinessUserStatus::Active->value,
                'joined_at' => $membership->joined_at ?? now(),
            ])->save();

            $this->logger->log('business_user.reactivated', $actor, $business, $membership, [
                'role' => $membership->role->value,
            ]);

            return $membership;
        });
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
