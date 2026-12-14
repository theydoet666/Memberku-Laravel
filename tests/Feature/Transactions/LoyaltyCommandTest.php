<?php

namespace Tests\Feature\Transactions;

use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Loyalty\StampWalletService;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyWallet;
use App\Models\Membership;
use App\Models\StampLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class LoyaltyCommandTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private function wallet(): LoyaltyWallet
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $membership = Membership::factory()->forBusiness($business)->create();
        $program = LoyaltyProgram::factory()->forBusiness($business)->active()->create();

        return app(StampWalletService::class)->walletFor($business, $membership, $program);
    }

    public function test_expire_command_posts_expiry_and_is_safe_to_repeat(): void
    {
        $wallet = $this->wallet();

        app(StampWalletService::class)->post($wallet, LedgerEntryType::Earn, 2, [
            'idempotency_key' => 'earn-command',
            'expires_at' => now()->subHour(),
        ]);

        $this->artisan('memberku:expire-stamps')->assertSuccessful();
        $this->artisan('memberku:expire-stamps')->assertSuccessful();

        $this->assertSame(1, StampLedger::query()
            ->where('entry_type', LedgerEntryType::Expire->value)
            ->count());

        $this->assertSame(0, $wallet->fresh()->balance_stamps);
    }

    public function test_reconcile_command_reports_drift_and_fixes_with_flag(): void
    {
        $wallet = $this->wallet();
        $wallet->forceFill(['balance_stamps' => 4])->save();

        $this->artisan('memberku:reconcile-loyalty-wallets')
            ->expectsOutputToContain('tidak sesuai')
            ->assertFailed();

        $wallet->refresh();
        $this->assertSame(4, $wallet->balance_stamps);

        $this->artisan('memberku:reconcile-loyalty-wallets', ['--fix' => true])
            ->assertSuccessful();

        $this->assertSame(0, $wallet->fresh()->balance_stamps);
    }
}
