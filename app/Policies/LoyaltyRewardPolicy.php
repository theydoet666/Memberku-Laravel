<?php

namespace App\Policies;

use App\Domain\Tenant\Enums\Permission;
use App\Models\LoyaltyReward;
use App\Models\User;

class LoyaltyRewardPolicy
{
    public function view(User $user, LoyaltyReward $reward): bool
    {
        return $user->hasBusinessPermission($reward->business_id, Permission::RewardView);
    }

    public function manage(User $user, LoyaltyReward $reward): bool
    {
        return $user->hasBusinessPermission($reward->business_id, Permission::RewardManage);
    }

    public function redeem(User $user, LoyaltyReward $reward): bool
    {
        return $user->hasBusinessPermission($reward->business_id, Permission::RewardRedeem)
            || $user->hasBusinessPermission($reward->business_id, Permission::RewardManage);
    }
}
