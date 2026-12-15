<?php

namespace Tests\Feature\Production;

use App\Domain\Loyalty\Enums\RuleType;
use App\Domain\Loyalty\WalletReconciliationService;
use App\Domain\Reporting\ReportFilters;
use App\Domain\Reporting\ReportingService;
use App\Domain\Rewards\RedemptionService;
use App\Domain\Transactions\TransactionService;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyStampRule;
use App\Models\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class LoadAndConcurrencySmokeTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_batch_transactions_redemptions_and_reporting_maintain_ledger_consistency(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = LoyaltyProgram::factory()->forBusiness($business)->active()->create();
        LoyaltyStampRule::factory()->forProgram($program)->create([
            'rule_type' => RuleType::PerTransaction->value,
            'stamps_per_transaction' => 2,
            'is_active' => true,
        ]);
        $reward = LoyaltyReward::factory()->forProgram($program)->active()->create([
            'stamp_cost' => 5,
            'stock_quantity' => 50,
        ]);

        $customers = collect(range(1, 10))->map(fn () => $this->createCustomer());
        $memberships = $customers->map(
            fn ($customer) => Membership::factory()->forBusiness($business)->forCustomer($customer)->create(),
        );

        $txService = app(TransactionService::class);
        $redemptionService = app(RedemptionService::class);

        $start = microtime(true);

        foreach ($memberships as $membership) {
            for ($i = 0; $i < 3; $i++) {
                $tx = $txService->createDraft($business, $membership, [
                    'idempotency_key' => 'load-tx-'.Str::uuid()->toString(),
                    'items' => [
                        [
                            'item_name' => 'Kopi',
                            'item_type' => 'product',
                            'quantity' => 1,
                            'unit_price' => '50000.00',
                        ],
                    ],
                ], $owner);
                $txService->complete($business, $tx, $owner, 'load-complete-'.Str::uuid()->toString());
            }

            // Each member now has 6 stamps; redeem 1 reward costing 5 stamps.
            $redemptionService->staffRedeem(
                $business,
                $membership,
                $reward,
                $owner,
                'load-redeem-'.Str::uuid()->toString(),
            );
        }

        $elapsed = microtime(true) - $start;

        $summary = app(ReportingService::class)->summary($business, ReportFilters::fromArray([]));

        $this->assertSame(30, $summary['transactions_completed']);
        $this->assertSame(60, $summary['stamps_earned']);
        $this->assertSame(50, $summary['stamps_redeemed']);
        $this->assertSame(10, $summary['redemptions_confirmed']);
        $this->assertSame([], app(WalletReconciliationService::class)->inspectForBusiness($business));
        $this->assertLessThan(15.0, $elapsed);
    }
}
