<?php

namespace App\Policies;

use App\Domain\Tenant\Enums\Permission;
use App\Models\BusinessSubscription;
use App\Models\User;

class BusinessSubscriptionPolicy
{
    public function view(User $user, BusinessSubscription $subscription): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        $business = $subscription->business;

        return $business !== null
            && $user->hasBusinessPermission($business, Permission::BillingView);
    }

    /**
     * Billing changes are platform-controlled until a payment provider is
     * approved. Tenant owners may view their plan and usage only.
     */
    public function manage(User $user, BusinessSubscription $subscription): bool
    {
        return $user->isSuperAdmin();
    }
}
