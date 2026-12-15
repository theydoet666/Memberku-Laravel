<?php

namespace Tests\Feature\Platform;

use App\Domain\Platform\Enums\PlanFeature;
use App\Domain\Platform\Enums\SubscriptionStatus;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class PlatformSubscriptionManagementTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_only_super_admins_can_reach_platform_billing_pages(): void
    {
        $owner = User::factory()->create();
        $this->createBusinessFor($owner);

        $this->actingAs($owner)->get(route('platform.plans'))->assertForbidden();
        $this->actingAs($owner)->get(route('platform.subscriptions'))->assertForbidden();
        $this->actingAs($owner)->get(route('platform.usage'))->assertForbidden();
        $this->actingAs($owner)->get(route('platform.operations'))->assertForbidden();
    }

    public function test_super_admin_can_open_every_platform_billing_page(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());

        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner);
        $subscription = $business->subscription()->firstOrFail();

        $this->get(route('platform.plans'))->assertOk()->assertSee('Paket langganan');
        $this->get(route('platform.subscriptions'))->assertOk()->assertSee('Langganan tenant');
        $this->get(route('platform.subscriptions.show', $subscription))
            ->assertOk()
            ->assertSee($business->name);
        $this->get(route('platform.usage'))->assertOk()->assertSee('Pemakaian kuota tenant');
        $this->get(route('platform.operations'))->assertOk()->assertSee('Operasional platform');
    }

    public function test_super_admin_can_create_a_plan_through_the_plans_component(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());

        Volt::test('platform.plans')
            ->set('code', 'pro-test')
            ->set('name', 'Pro Test')
            ->set('description', 'Paket pengujian.')
            ->set('price_amount', '99000')
            ->set('currency', 'IDR')
            ->set('billing_interval', 'monthly')
            ->set('trial_days', '7')
            ->set('staff_limit', '10')
            ->set('member_limit', '1000')
            ->set('program_limit', '5')
            ->set('monthly_transaction_limit', '5000')
            ->set('features', [PlanFeature::Loyalty->value, PlanFeature::Reports->value])
            ->set('is_active', true)
            ->set('sort_order', '5')
            ->call('save')
            ->assertHasNoErrors();

        $plan = SubscriptionPlan::query()->where('code', 'pro-test')->firstOrFail();

        $this->assertSame('Pro Test', $plan->name);
        $this->assertSame(10, $plan->staff_limit);
        $this->assertTrue($plan->hasFeature(PlanFeature::Reports));
        $this->assertFalse($plan->hasFeature(PlanFeature::Audit));
    }

    public function test_super_admin_can_change_a_subscription_status_and_plan(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());

        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner);
        $subscription = $business->subscription()->firstOrFail();
        $plan = SubscriptionPlan::factory()->create(['code' => 'enterprise-test']);

        Volt::test('platform.subscription', ['subscription' => $subscription])
            ->set('planId', (string) $plan->getKey())
            ->call('changePlan')
            ->assertHasNoErrors();

        $this->assertSame($plan->getKey(), $subscription->refresh()->subscription_plan_id);

        Volt::test('platform.subscription', ['subscription' => $subscription])
            ->set('statusReason', 'Pembayaran manual diterima')
            ->call('changeStatus', SubscriptionStatus::Active->value)
            ->assertHasNoErrors();

        $this->assertSame(SubscriptionStatus::Active, $subscription->refresh()->status);
    }
}
