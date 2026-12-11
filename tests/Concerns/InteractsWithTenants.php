<?php

namespace Tests\Concerns;

use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\BusinessUser;
use App\Models\User;

trait InteractsWithTenants
{
    protected function createCategory(array $attributes = []): BusinessCategory
    {
        return BusinessCategory::factory()->create($attributes);
    }

    protected function createBusiness(array $attributes = []): Business
    {
        if (! array_key_exists('business_category_id', $attributes)) {
            $attributes['business_category_id'] = $this->createCategory()->getKey();
        }

        return Business::factory()->create($attributes);
    }

    protected function createBusinessFor(User $owner, array $attributes = []): Business
    {
        $business = $this->createBusiness($attributes);

        $this->addMember($business, $owner, BusinessRole::Owner);

        return $business;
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
