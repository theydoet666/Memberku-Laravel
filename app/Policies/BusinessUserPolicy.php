<?php

namespace App\Policies;

use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\Permission;
use App\Models\BusinessUser;
use App\Models\User;

class BusinessUserPolicy
{
    public function view(User $user, BusinessUser $businessUser): bool
    {
        return $user->hasBusinessPermission($businessUser->business_id, Permission::StaffView);
    }

    public function update(User $user, BusinessUser $businessUser): bool
    {
        if ($businessUser->role === BusinessRole::Owner) {
            return false;
        }

        return $user->hasBusinessPermission($businessUser->business_id, Permission::StaffManage);
    }
}
