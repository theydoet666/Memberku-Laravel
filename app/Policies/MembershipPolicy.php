<?php

namespace App\Policies;

use App\Domain\Tenant\Enums\Permission;
use App\Models\Membership;
use App\Models\User;

class MembershipPolicy
{
    public function view(User $user, Membership $membership): bool
    {
        if ((int) $membership->customer_id === (int) $user->getKey()) {
            return true;
        }

        return $user->hasBusinessPermission($membership->business_id, Permission::MembershipView);
    }

    public function manage(User $user, Membership $membership): bool
    {
        return $user->hasBusinessPermission($membership->business_id, Permission::MembershipManage);
    }
}
