<?php

namespace App\Policies;

use App\Domain\Tenant\Enums\Permission;
use App\Models\LoyaltyProgram;
use App\Models\User;

class LoyaltyProgramPolicy
{
    public function view(User $user, LoyaltyProgram $program): bool
    {
        return $user->hasBusinessPermission($program->business_id, Permission::LoyaltyView);
    }

    public function update(User $user, LoyaltyProgram $program): bool
    {
        return $user->hasBusinessPermission($program->business_id, Permission::LoyaltyManage);
    }

    public function delete(User $user, LoyaltyProgram $program): bool
    {
        return $program->isDraft()
            && $user->hasBusinessPermission($program->business_id, Permission::LoyaltyManage);
    }

    public function manageRules(User $user, LoyaltyProgram $program): bool
    {
        return $user->hasBusinessPermission($program->business_id, Permission::LoyaltyManage);
    }
}
