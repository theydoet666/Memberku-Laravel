<?php

namespace Tests\Concerns;

use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\User;

trait InteractsWithTenants
{
    protected function createBusiness(array $attributes = []): Business
    {
        return Business::factory()->create($attributes);
    }

    protected function addMember(
        Business $business,
        User $user,
        BusinessRole $role = BusinessRole::Staff,
        BusinessUserStatus $status = BusinessUserStatus::Active,
    ): BusinessUser {
        return BusinessUser::factory()->create([
            'business_id' => $business->getKey(),
            'user_id' => $user->getKey(),
            'role' => $role->value,
            'status' => $status->value,
            'joined_at' => $status === BusinessUserStatus::Active ? now() : null,
        ]);
    }

    protected function createCustomer(array $attributes = []): User
    {
        return User::factory()->create($attributes);
    }
}
