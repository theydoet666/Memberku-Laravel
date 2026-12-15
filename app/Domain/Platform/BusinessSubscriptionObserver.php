<?php

namespace App\Domain\Platform;

use App\Models\Business;

class BusinessSubscriptionObserver
{
    public function __construct(private SubscriptionService $subscriptions) {}

    /**
     * Every new tenant starts on the default plan's trial immediately so quota
     * checks and entitlement middleware never see a business without a plan.
     */
    public function created(Business $business): void
    {
        $this->subscriptions->provision($business);
    }
}
