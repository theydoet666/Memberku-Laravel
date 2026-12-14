<?php

namespace Tests\Feature\Rewards;

use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Loyalty\StampWalletService;
use App\Domain\Rewards\Enums\RedemptionStatus;
use App\Domain\Rewards\RedemptionService;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class ExpireRedemptionsCommandTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_command_expires_pending_redemptions_with_expired_tokens(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = LoyaltyProgram::factory()->forBusiness($business)->active()->create();
        $reward = LoyaltyReward::factory()
            ->forProgram($program)
            ->active()
            ->create(['stamp_cost' => 5, 'stock_quantity' => 10]);

        $otherReward = LoyaltyReward::factory()
            ->forProgram($program)
            ->active()
            ->create(['stamp_cost' => 3, 'stock_quantity' => 10]);

        $customer = $this->createCustomer();
        $membership = Membership::factory()
            ->forBusiness($business)
            ->forCustomer($customer)
            ->create();

        $wallets = app(StampWalletService::class);
        $wallet = $wallets->walletFor($business, $membership, $program);
        $wallets->post($wallet, LedgerEntryType::Earn, 12, [
            'idempotency_key' => 'seed:'.Str::uuid()->toString(),
        ]);

        $redemptions = app(RedemptionService::class);

        $expired = $redemptions->request($business, $membership, $reward, $customer);
        $expired['redemption']->token->forceFill(['expires_at' => now()->subMinute()])->save();

        $active = $redemptions->request($business, $membership, $otherReward, $customer);

        $this->artisan('memberku:expire-redemptions')
            ->expectsOutputToContain('1 penukaran reward kedaluwarsa diproses.')
            ->assertSuccessful();

        $this->assertSame(RedemptionStatus::Expired, $expired['redemption']->fresh()->status);
        $this->assertSame(RedemptionStatus::Pending, $active['redemption']->fresh()->status);

        // Stamps and stock were never charged for an expired pending redemption.
        $this->assertSame(12, (int) $membership->loyaltyWallets()->first()->balance_stamps);
        $this->assertSame(0, (int) $reward->fresh()->redeemed_quantity);

        // A second run is a no-op.
        $this->artisan('memberku:expire-redemptions')
            ->expectsOutputToContain('0 penukaran reward kedaluwarsa diproses.')
            ->assertSuccessful();
    }
}
