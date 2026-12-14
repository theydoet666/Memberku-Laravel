<?php

namespace Tests\Feature\Reporting;

use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Loyalty\StampWalletService;
use App\Domain\Loyalty\WalletReconciliationService;
use App\Domain\Membership\Enums\MembershipStatus;
use App\Domain\Reporting\ReportFilters;
use App\Domain\Reporting\ReportingService;
use App\Domain\Rewards\Enums\RedemptionStatus;
use App\Domain\Transactions\Enums\TransactionStatus;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\Membership;
use App\Models\RewardRedemption;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class ReportingServiceTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_summary_aggregates_members_transactions_stamps_and_redemptions_accurately(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner, ['timezone' => 'Asia/Jakarta']);
        $program = LoyaltyProgram::factory()->forBusiness($business)->active()->create();
        $reward = LoyaltyReward::factory()->forProgram($program)->active()->create([
            'stamp_cost' => 5,
            'stock_quantity' => 10,
            'redeemed_quantity' => 2,
        ]);

        $customerA = $this->createCustomer();
        $customerB = $this->createCustomer();
        $membershipA = Membership::factory()->forBusiness($business)->forCustomer($customerA)->create([
            'status' => MembershipStatus::Active->value,
            'joined_at' => CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Jakarta')->utc(),
        ]);
        $membershipB = Membership::factory()->forBusiness($business)->forCustomer($customerB)->create([
            'status' => MembershipStatus::Suspended->value,
            'joined_at' => CarbonImmutable::parse('2026-12-11 10:00:00', 'Asia/Jakarta')->utc(),
        ]);

        Transaction::factory()->forMembership($membershipA)->create([
            'status' => TransactionStatus::Completed->value,
            'total_amount' => '150000.00',
            'occurred_at' => CarbonImmutable::parse('2026-12-10 12:00:00', 'Asia/Jakarta')->utc(),
            'recorded_by' => $owner->getKey(),
        ]);
        Transaction::factory()->forMembership($membershipA)->create([
            'status' => TransactionStatus::Voided->value,
            'total_amount' => '50000.00',
            'occurred_at' => CarbonImmutable::parse('2026-12-10 13:00:00', 'Asia/Jakarta')->utc(),
            'recorded_by' => $owner->getKey(),
        ]);

        $wallets = app(StampWalletService::class);
        $wallet = $wallets->walletFor($business, $membershipA, $program);
        $wallets->post($wallet, LedgerEntryType::Earn, 8, [
            'idempotency_key' => (string) Str::uuid(),
            'actor' => $owner,
            'posted_at' => CarbonImmutable::parse('2026-12-10 12:00:00', 'Asia/Jakarta')->utc(),
        ]);
        $wallets->post($wallet, LedgerEntryType::Redeem, -5, [
            'idempotency_key' => (string) Str::uuid(),
            'actor' => $owner,
            'posted_at' => CarbonImmutable::parse('2026-12-10 14:00:00', 'Asia/Jakarta')->utc(),
        ]);
        $wallets->post($wallet, LedgerEntryType::Adjustment, 2, [
            'idempotency_key' => (string) Str::uuid(),
            'actor' => $owner,
            'reason' => 'Bonus koreksi',
            'posted_at' => CarbonImmutable::parse('2026-12-10 15:00:00', 'Asia/Jakarta')->utc(),
        ]);

        RewardRedemption::factory()->forReward($reward, $membershipA)->create([
            'loyalty_wallet_id' => $wallet->getKey(),
            'status' => RedemptionStatus::Fulfilled->value,
            'stamps_charged' => 5,
            'requested_at' => CarbonImmutable::parse('2026-12-10 14:00:00', 'Asia/Jakarta')->utc(),
            'confirmed_by_user_id' => $owner->getKey(),
        ]);

        $filters = ReportFilters::fromArray([
            'date_from' => '2026-12-10',
            'date_to' => '2026-12-12',
        ]);

        $reporting = app(ReportingService::class);
        $summary = $reporting->summary($business, $filters);

        $this->assertSame(1, $summary['active_members']);
        $this->assertSame(2, $summary['new_members']);
        $this->assertSame(1, $summary['transactions_completed']);
        $this->assertSame(1, $summary['transactions_voided_or_refunded']);
        $this->assertSame('150000.00', $summary['transactions_revenue']);
        $this->assertSame(8, $summary['stamps_earned']);
        $this->assertSame(5, $summary['stamps_redeemed']);
        $this->assertSame(2, $summary['stamps_adjusted']);
        $this->assertSame(1, $summary['redemptions_fulfilled']);

        $stockReport = $reporting->rewardAndStockReport($business, $filters);
        $this->assertCount(1, $stockReport);
        $this->assertSame(8, $stockReport[0]['remaining_stock']);
        $this->assertSame(1, $stockReport[0]['period_fulfilled']);
    }

    public function test_date_boundaries_respect_business_timezone(): void
    {
        $owner = $this->createCustomer();
        // Asia/Jakarta is UTC+7: 2026-12-10 00:30:00 WIB == 2026-12-09 17:30:00 UTC.
        $business = $this->createBusinessFor($owner, ['timezone' => 'Asia/Jakarta']);
        $customer = $this->createCustomer();
        $membership = Membership::factory()->forBusiness($business)->forCustomer($customer)->create([
            'joined_at' => CarbonImmutable::parse('2026-12-09 17:30:00', 'UTC'),
        ]);

        Transaction::factory()->forMembership($membership)->create([
            'status' => TransactionStatus::Completed->value,
            'total_amount' => '25000.00',
            'occurred_at' => CarbonImmutable::parse('2026-12-09 17:30:00', 'UTC'),
            'recorded_by' => $owner->getKey(),
        ]);

        $reporting = app(ReportingService::class);

        $dec10Summary = $reporting->summary($business, ReportFilters::fromArray([
            'date_from' => '2026-12-10',
            'date_to' => '2026-12-10',
        ]));

        $dec09Summary = $reporting->summary($business, ReportFilters::fromArray([
            'date_from' => '2026-12-09',
            'date_to' => '2026-12-09',
        ]));

        $this->assertSame(1, $dec10Summary['new_members']);
        $this->assertSame(1, $dec10Summary['transactions_completed']);
        $this->assertSame(0, $dec09Summary['new_members']);
        $this->assertSame(0, $dec09Summary['transactions_completed']);
    }

    public function test_member_segments_and_reconciliation_mismatch_detection_are_tenant_scoped(): void
    {
        $ownerA = $this->createCustomer();
        $ownerB = $this->createCustomer();
        $businessA = $this->createBusinessFor($ownerA);
        $businessB = $this->createBusinessFor($ownerB);

        $programA = LoyaltyProgram::factory()->forBusiness($businessA)->active()->create();
        $programB = LoyaltyProgram::factory()->forBusiness($businessB)->active()->create();

        $cust1 = $this->createCustomer();
        $cust2 = $this->createCustomer();
        $m1 = Membership::factory()->forBusiness($businessA)->forCustomer($cust1)->create();
        $m2 = Membership::factory()->forBusiness($businessA)->forCustomer($cust2)->create();
        $mB = Membership::factory()->forBusiness($businessB)->forCustomer($cust1)->create();

        Transaction::factory()->forMembership($m1)->create(['status' => TransactionStatus::Completed->value]);

        $wallets = app(StampWalletService::class);
        $walletA = $wallets->walletFor($businessA, $m1, $programA);
        $wallets->post($walletA, LedgerEntryType::Earn, 4, ['idempotency_key' => (string) Str::uuid()]);

        $walletB = $wallets->walletFor($businessB, $mB, $programB);
        $wallets->post($walletB, LedgerEntryType::Earn, 3, ['idempotency_key' => (string) Str::uuid()]);

        // Simulate drift only on businessB's wallet.
        DB::table('loyalty_wallets')->where('id', $walletB->getKey())->update(['balance_stamps' => 99]);

        $reconciler = app(WalletReconciliationService::class);
        $this->assertSame([], $reconciler->inspectForBusiness($businessA));

        $mismatchesB = $reconciler->inspectForBusiness($businessB);
        $this->assertCount(1, $mismatchesB);
        $this->assertSame(99, $mismatchesB[0]['stored']);
        $this->assertSame(3, $mismatchesB[0]['expected']);

        $reporting = app(ReportingService::class);
        $withStamps = $reporting->memberSegmentQuery($businessA, 'with_stamps')->pluck('id')->all();
        $noTx = $reporting->memberSegmentQuery($businessA, 'no_transactions')->pluck('id')->all();

        $this->assertSame([$m1->getKey()], $withStamps);
        $this->assertSame([$m2->getKey()], $noTx);
    }
}
