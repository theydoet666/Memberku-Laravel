<?php

namespace Tests\Feature\Transactions;

use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Loyalty\StampExpiryService;
use App\Domain\Loyalty\StampWalletService;
use App\Domain\Loyalty\WalletReconciliationService;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyWallet;
use App\Models\Membership;
use App\Models\StampLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class StampEngineTest extends TestCase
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

    public function test_wallet_balance_follows_ledger(): void
    {
        $wallets = app(StampWalletService::class);
        $wallet = $this->wallet();

        $wallets->post($wallet, LedgerEntryType::Earn, 3, [
            'idempotency_key' => 'earn-1',
            'expires_at' => now()->addYear(),
        ]);

        $wallets->post($wallet, LedgerEntryType::Adjustment, -1, [
            'idempotency_key' => 'adjust-1',
            'reason' => 'Koreksi',
        ]);

        $this->assertSame(2, $wallet->fresh()->balance_stamps);
        $this->assertSame(3, $wallet->fresh()->lifetime_earned);
        $this->assertSame(2, (int) StampLedger::query()->sum('stamps_delta'));
    }

    public function test_ledger_is_append_only(): void
    {
        $wallet = $this->wallet();
        $ledger = app(StampWalletService::class)->post($wallet, LedgerEntryType::Earn, 1, [
            'idempotency_key' => 'earn-immutable',
        ]);

        try {
            $ledger->forceFill(['reason' => 'diubah'])->save();
            $this->fail('Ledger update should throw.');
        } catch (LogicException) {
            // expected
        }

        $this->expectException(LogicException::class);
        $ledger->delete();
    }

    public function test_expiry_is_per_lot_and_idempotent(): void
    {
        $wallets = app(StampWalletService::class);
        $expiry = app(StampExpiryService::class);

        $wallet = $this->wallet();

        $wallets->post($wallet, LedgerEntryType::Earn, 2, [
            'idempotency_key' => 'earn-expired',
            'expires_at' => now()->subDay(),
        ]);

        $wallets->post($wallet, LedgerEntryType::Earn, 3, [
            'idempotency_key' => 'earn-active',
            'expires_at' => now()->addDay(),
        ]);

        $this->assertSame(5, $wallet->fresh()->balance_stamps);

        $this->assertSame(1, $expiry->expireDue());
        $this->assertSame(3, $wallet->fresh()->balance_stamps);

        $expire = StampLedger::query()
            ->where('entry_type', LedgerEntryType::Expire->value)
            ->firstOrFail();

        $this->assertSame(-2, $expire->stamps_delta);
        $this->assertSame('expire:'.$expire->source_id, $expire->idempotency_key);

        $this->assertSame(0, $expiry->expireDue());
        $this->assertSame(1, StampLedger::query()
            ->where('entry_type', LedgerEntryType::Expire->value)
            ->count());
    }

    public function test_reconciliation_detects_and_fixes_drift(): void
    {
        $wallet = $this->wallet();
        $wallet->forceFill(['balance_stamps' => 9])->save();

        $reconciliation = app(WalletReconciliationService::class);

        $mismatches = $reconciliation->inspect();

        $this->assertCount(1, $mismatches);
        $this->assertSame(9, $mismatches[0]['stored']);
        $this->assertSame(0, $mismatches[0]['expected']);

        $this->assertSame(1, $reconciliation->fix());
        $this->assertSame(0, $wallet->fresh()->balance_stamps);
        $this->assertSame([], $reconciliation->inspect());
    }

    public function test_wallet_cannot_go_negative(): void
    {
        $wallets = app(StampWalletService::class);
        $wallet = $this->wallet();

        $this->expectException(ValidationException::class);

        $wallets->post($wallet, LedgerEntryType::Adjustment, -1, [
            'idempotency_key' => 'adjust-negative',
            'reason' => 'Koreksi',
        ]);
    }

    public function test_wallet_is_tenant_scoped(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = LoyaltyProgram::factory()->forBusiness($business)->active()->create();

        $otherBusiness = $this->createBusiness();
        $foreignMembership = Membership::factory()->forBusiness($otherBusiness)->create();

        $this->expectException(ValidationException::class);

        app(StampWalletService::class)->walletFor($business, $foreignMembership, $program);
    }
}
