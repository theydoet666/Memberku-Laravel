<?php

namespace App\Policies;

use App\Domain\Tenant\Enums\Permission;
use App\Models\RewardRedemption;
use App\Models\User;

class RewardRedemptionPolicy
{
    public function view(User $user, RewardRedemption $redemption): bool
    {
        $membership = $redemption->membership;

        if ($membership !== null && (int) $membership->customer_id === (int) $user->getKey()) {
            return true;
        }

        return $user->hasBusinessPermission($redemption->business_id, Permission::RewardView)
            || $user->hasBusinessPermission($redemption->business_id, Permission::RewardRedeem)
            || $user->hasBusinessPermission($redemption->business_id, Permission::RewardManage);
    }

    public function redeem(User $user, RewardRedemption $redemption): bool
    {
        return $user->hasBusinessPermission($redemption->business_id, Permission::RewardRedeem)
            || $user->hasBusinessPermission($redemption->business_id, Permission::RewardManage);
    }

    public function cancel(User $user, RewardRedemption $redemption): bool
    {
        return $this->redeem($user, $redemption);
    }
}
