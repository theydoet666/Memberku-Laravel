<?php

namespace Tests\Feature\Platform;

use App\Domain\Platform\Enums\SubscriptionEventType;
use App\Domain\Platform\Enums\SubscriptionStatus;
use App\Domain\Platform\SubscriptionService;
use App\Models\Business;
use App\Models\BusinessSubscription;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class SubscriptionLifecycleTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private function service(): SubscriptionService
    {
        return app(SubscriptionService::class);
    }

    private function defaultPlan(): SubscriptionPlan
    {
        return SubscriptionPlan::query()->where('code', 'starter')->firstOrFail();
    }

    private function subscription(Business $business): BusinessSubscription
    {
        return $business->subscription()->firstOrFail();
    }

    public function test_new_business_is_provisioned_on_the_default_trial_plan(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $subscription = $this->subscription($business);

        $this->assertSame(SubscriptionStatus::Trial, $subscription->status);
        $this->assertSame($this->defaultPlan()->getKey(), $subscription->subscription_plan_id);
        $this->assertNotNull($subscription->trial_ends_at);
        $this->assertTrue($subscription->allowsAccess());
        $this->assertTrue($subscription->trial_ends_at->between(now()->addDays(13), now()->addDays(15)));

        $this->assertTrue(SubscriptionEvent::query()
            ->where('business_id', $business->getKey())
            ->where('event_type', SubscriptionEventType::TrialStarted->value)
            ->exists());
    }

    public function test_status_changes_follow_the_allowed_state_machine(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $subscription = $this->subscription($business);

        $this->service()->changeStatus($subscription, SubscriptionStatus::Active, $owner);
        $this->assertSame(SubscriptionStatus::Active, $subscription->refresh()->status);

        $this->service()->changeStatus($subscription, SubscriptionStatus::PastDue, $owner);
        $this->assertSame(SubscriptionStatus::PastDue, $subscription->refresh()->status);
        $this->assertNotNull($subscription->refresh()->grace_ends_at);

        $this->service()->changeStatus($subscription, SubscriptionStatus::Suspended, $owner);
        $this->assertSame(SubscriptionStatus::Suspended, $subscription->refresh()->status);

        $this->service()->changeStatus($subscription, SubscriptionStatus::Active, $owner);
        $this->assertSame(SubscriptionStatus::Active, $subscription->refresh()->status);
        $this->assertNull($subscription->refresh()->grace_ends_at);

        $this->service()->changeStatus($subscription, SubscriptionStatus::Cancelled, $owner);
        $this->assertSame(SubscriptionStatus::Cancelled, $subscription->refresh()->status);

        $this->expectException(ValidationException::class);
        $this->service()->changeStatus($subscription, SubscriptionStatus::Active, $owner);
    }

    public function test_changing_plan_records_an_event_and_is_idempotent(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $subscription = $this->subscription($business);
        $plan = SubscriptionPlan::factory()->create(['code' => 'growth-test']);

        $this->service()->changePlan($subscription, $plan, $owner, 'plan-switch-1');

        $this->assertSame($plan->getKey(), $subscription->refresh()->subscription_plan_id);
        $this->assertSame(1, SubscriptionEvent::query()
            ->where('business_id', $business->getKey())
            ->where('event_type', SubscriptionEventType::PlanChanged->value)
            ->count());

        $this->service()->changePlan($subscription, $plan, $owner, 'plan-switch-1');

        $this->assertSame(1, SubscriptionEvent::query()
            ->where('business_id', $business->getKey())
            ->where('event_type', SubscriptionEventType::PlanChanged->value)
            ->count());
    }

    public function test_renew_starts_a_fresh_period_and_activates_the_subscription(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $subscription = $this->subscription($business);

        $subscription->forceFill([
            'status' => SubscriptionStatus::PastDue->value,
            'current_period_end' => now()->subDay()->toDateString(),
            'grace_ends_at' => now()->subDay(),
        ])->save();

        $renewed = $this->service()->renew($subscription->refresh(), $owner);

        $this->assertSame(SubscriptionStatus::Active, $renewed->status);
        $this->assertTrue($renewed->current_period_end->isFuture());
        $this->assertNull($renewed->grace_ends_at);
    }

    public function test_process_due_expires_trials_and_moves_lapsed_periods_through_grace(): void
    {
        Carbon::setTestNow('2026-03-01 10:00:00');

        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $subscription = $this->subscription($business);

        $subscription->forceFill([
            'status' => SubscriptionStatus::Trial->value,
            'trial_ends_at' => now()->subMinute(),
        ])->save();

        $counts = $this->service()->processDue();

        $this->assertSame(1, $counts['trial_expired']);
        $this->assertSame(SubscriptionStatus::Expired, $subscription->refresh()->status);

        $subscription->forceFill([
            'status' => SubscriptionStatus::Active->value,
            'trial_ends_at' => null,
            'current_period_end' => now()->subDay()->toDateString(),
            'cancel_at_period_end' => false,
        ])->save();

        $counts = $this->service()->processDue();

        $this->assertSame(1, $counts['past_due']);
        $this->assertSame(SubscriptionStatus::PastDue, $subscription->refresh()->status);
        $this->assertNotNull($subscription->refresh()->grace_ends_at);

        $subscription->forceFill(['grace_ends_at' => now()->subMinute()])->save();

        $counts = $this->service()->processDue();

        $this->assertSame(1, $counts['suspended']);
        $this->assertSame(SubscriptionStatus::Suspended, $subscription->refresh()->status);

        Carbon::setTestNow();
    }

    public function test_scheduled_cancellation_finishes_at_the_end_of_the_period(): void
    {
        Carbon::setTestNow('2026-04-01 10:00:00');

        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $subscription = $this->subscription($business);

        $this->service()->scheduleCancellation($subscription, $owner);

        $subscription->refresh()->forceFill([
            'status' => SubscriptionStatus::Active->value,
            'current_period_end' => now()->subDay()->toDateString(),
        ])->save();

        $counts = $this->service()->processDue();

        $this->assertSame(1, $counts['cancelled']);
        $this->assertSame(SubscriptionStatus::Cancelled, $subscription->refresh()->status);
        $this->assertFalse($subscription->refresh()->cancel_at_period_end);

        Carbon::setTestNow();
    }

    public function test_subscription_suspension_blocks_tenant_pages_but_keeps_billing_reachable(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $this->subscription($business)->forceFill([
            'status' => SubscriptionStatus::Suspended->value,
        ])->save();

        $this->actingAs($owner)
            ->get(route('business.dashboard', $business))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('business.members', $business))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('business.billing', $business))
            ->assertOk()
            ->assertSee('Langganan');
    }

    public function test_process_subscriptions_command_runs_the_lifecycle(): void
    {
        Carbon::setTestNow('2026-05-01 10:00:00');

        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $this->subscription($business)->forceFill([
            'status' => SubscriptionStatus::Trial->value,
            'trial_ends_at' => now()->subMinute(),
        ])->save();

        $this->artisan('memberku:process-subscriptions')
            ->expectsOutputToContain('Trial kedaluwarsa: 1')
            ->assertSuccessful();

        $this->assertSame(SubscriptionStatus::Expired, $this->subscription($business)->status);

        Carbon::setTestNow();
    }
}
