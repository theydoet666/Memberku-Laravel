<?php

namespace Tests\Feature\Platform;

use App\Domain\Platform\Enums\PlanFeature;
use App\Domain\Platform\Enums\SubscriptionStatus;
use App\Domain\Platform\SubscriptionService;
use App\Models\Business;
use App\Models\SubscriptionPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class SubscriptionEntitlementTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private function assignPlan(Business $business, SubscriptionPlan $plan): void
    {
        $business->subscription()->firstOrFail()
            ->forceFill(['subscription_plan_id' => $plan->getKey()])
            ->save();
    }

    public function test_plan_features_are_reported_by_the_subscription_service(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $service = app(SubscriptionService::class);

        $this->assertTrue($service->hasFeature($business, PlanFeature::Reports));
        $this->assertTrue($service->hasFeature($business, 'loyalty'));
    }

    public function test_routes_gated_by_unavailable_plan_features_return_forbidden(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $plan = SubscriptionPlan::factory()->create([
            'code' => 'basic-no-reports',
            'features' => [PlanFeature::Loyalty->value],
        ]);

        $this->assignPlan($business, $plan);

        $this->actingAs($owner)->get(route('business.reports.index', $business))->assertForbidden();
        $this->actingAs($owner)->get(route('business.audit.index', $business))->assertForbidden();
    }

    public function test_routes_remain_available_when_the_plan_includes_the_feature(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $this->actingAs($owner)->get(route('business.reports.index', $business))->assertOk();
        $this->actingAs($owner)->get(route('business.loyalty.index', $business))->assertOk();
        $this->actingAs($owner)->get(route('business.rewards.index', $business))->assertOk();
        $this->actingAs($owner)->get(route('business.audit.index', $business))->assertOk();
    }

    public function test_a_suspended_subscription_blocks_feature_routes_as_well(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $business->subscription()->firstOrFail()->forceFill([
            'status' => SubscriptionStatus::Suspended->value,
        ])->save();

        $this->actingAs($owner)->get(route('business.loyalty.index', $business))->assertForbidden();
    }
}
