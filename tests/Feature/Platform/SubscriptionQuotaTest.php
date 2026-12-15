<?php

namespace Tests\Feature\Platform;

use App\Domain\Loyalty\LoyaltyProgramService;
use App\Domain\Membership\Enums\MembershipSource;
use App\Domain\Membership\MembershipService;
use App\Domain\Platform\Enums\UsageMetric;
use App\Domain\Platform\SubscriptionUsageService;
use App\Domain\Tenant\BusinessInvitationService;
use App\Domain\Tenant\BusinessUserService;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Domain\Transactions\TransactionService;
use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyStampRule;
use App\Models\Membership;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionUsageCounter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class SubscriptionQuotaTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private function assignPlan(Business $business, SubscriptionPlan $plan): void
    {
        $business->subscription()->firstOrFail()
            ->forceFill(['subscription_plan_id' => $plan->getKey()])
            ->save();
    }

    public function test_staff_quota_blocks_an_extra_invitation(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $this->assignPlan($business, SubscriptionPlan::factory()->withLimits(['staff' => 1])->create());

        $first = User::factory()->create();
        $second = User::factory()->create();

        app(BusinessInvitationService::class)->invite($business, $owner, $first->email, BusinessRole::Staff);

        $this->expectException(ValidationException::class);
        app(BusinessInvitationService::class)->invite($business, $owner, $second->email, BusinessRole::Staff);
    }

    public function test_staff_quota_blocks_reactivating_a_member_beyond_the_limit(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $this->assignPlan($business, SubscriptionPlan::factory()->withLimits(['staff' => 1])->create());

        $this->addMember($business, User::factory()->create(), BusinessRole::Staff);

        $invited = BusinessUser::factory()->create([
            'business_id' => $business->getKey(),
            'user_id' => User::factory()->create()->getKey(),
            'role' => BusinessRole::Staff->value,
            'status' => BusinessUserStatus::Invited->value,
            'joined_at' => null,
        ]);

        $this->expectException(ValidationException::class);
        app(BusinessUserService::class)->reactivate($business, $invited, $owner);
    }

    public function test_member_quota_blocks_new_memberships(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $this->assignPlan($business, SubscriptionPlan::factory()->withLimits(['member' => 0])->create());

        $customer = User::factory()->create();

        $this->expectException(ValidationException::class);
        app(MembershipService::class)->join($business, $customer, MembershipSource::SelfSignup, $owner);
    }

    public function test_program_quota_blocks_new_loyalty_programs(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $this->assignPlan($business, SubscriptionPlan::factory()->withLimits(['program' => 0])->create());

        $this->expectException(ValidationException::class);
        app(LoyaltyProgramService::class)->create($business, ['name' => 'Program Penuh'], $owner);
    }

    public function test_transaction_quota_counts_completed_transactions_for_the_period(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $this->assignPlan($business, SubscriptionPlan::factory()->withLimits(['transaction' => 1])->create());

        $membership = Membership::factory()->forBusiness($business)->create();
        $program = LoyaltyProgram::factory()->forBusiness($business)->active()->create();
        LoyaltyStampRule::factory()->forProgram($program)->create(['stamps_per_transaction' => 1]);

        $service = app(TransactionService::class);
        $data = [
            'items' => [[
                'item_code' => 'KOPI',
                'item_name' => 'Kopi susu',
                'item_type' => 'product',
                'quantity' => 1,
                'unit_price' => 25000,
            ]],
        ];

        $first = $service->createDraft($business, $membership, $data, $owner);
        $service->complete($business, $first, $owner);

        $this->assertSame(1, app(SubscriptionUsageService::class)->used($business, UsageMetric::Transaction));
        $this->assertSame(1, (int) SubscriptionUsageCounter::query()
            ->where('business_id', $business->getKey())
            ->where('metric', UsageMetric::Transaction->value)
            ->value('used_value'));

        $second = $service->createDraft($business, $membership, $data, $owner);

        $this->expectException(ValidationException::class);
        $service->complete($business, $second, $owner);
    }

    public function test_usage_snapshot_reports_used_limits_and_remaining_capacity(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $this->assignPlan($business, SubscriptionPlan::factory()->withLimits([
            'staff' => 5,
            'member' => 10,
            'program' => 2,
            'transaction' => 100,
        ])->create());

        $this->addMember($business, User::factory()->create(), BusinessRole::Staff);
        Membership::factory()->forBusiness($business)->count(2)->create();

        $snapshot = app(SubscriptionUsageService::class)->snapshot($business);

        $this->assertSame(1, $snapshot->used(UsageMetric::Staff));
        $this->assertSame(2, $snapshot->used(UsageMetric::Member));
        $this->assertSame(5, $snapshot->limit(UsageMetric::Staff));
        $this->assertSame(8, $snapshot->remaining(UsageMetric::Member));
        $this->assertFalse($snapshot->isAtLimit(UsageMetric::Member));
    }
}
