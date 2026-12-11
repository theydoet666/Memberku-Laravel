<?php

namespace App\Domain\Tenant;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BusinessUserService
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * Invite an existing account to a business.
     *
     * The full invitation email flow is delivered in Phase 03; this service
     * records the invited membership and the audit trail.
     */
    public function invite(
        Business $business,
        User $actor,
        string $email,
        BusinessRole $role,
    ): BusinessUser {
        $this->ensureBusinessIsActive($business);

        Gate::forUser($actor)->authorize('manageStaff', $business);

        if ($role === BusinessRole::Owner) {
            throw ValidationException::withMessages([
                'role' => 'Owner tidak dapat diundang; usaha hanya memiliki satu owner.',
            ]);
        }

        $invitee = User::query()
            ->where('email', Str::lower(trim($email)))
            ->first();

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

        $membership = BusinessUser::query()
            ->where('business_id', $business->getKey())
            ->where('user_id', $invitee->getKey())
            ->first();

        if ($membership !== null && $membership->status !== BusinessUserStatus::Inactive) {
            throw ValidationException::withMessages([
                'email' => 'Akun tersebut sudah menjadi bagian dari usaha ini.',
            ]);
        }

        if ($membership === null) {
            $membership = new BusinessUser([
                'business_id' => $business->getKey(),
                'user_id' => $invitee->getKey(),
            ]);
        }

        $membership->forceFill([
            'role' => $role->value,
            'status' => BusinessUserStatus::Invited->value,
            'invited_by' => $actor->getKey(),
            'joined_at' => null,
        ])->save();

        $this->logger->log('business_user.invited', $actor, $business, $membership, [
            'role' => $role->value,
            'invitee_user_id' => $invitee->getKey(),
        ]);

        return $membership;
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

        $this->logger->log('business_user.deactivated', $actor, $business, $membership, [
            'role' => $membership->role->value,
        ]);

        return $membership;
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
