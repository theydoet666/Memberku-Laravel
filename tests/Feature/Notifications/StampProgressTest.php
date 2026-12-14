<?php

namespace Tests\Feature\Notifications;

use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Loyalty\StampWalletService;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class StampProgressTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_wallet_reports_nearest_future_expiry(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = LoyaltyProgram::factory()->forBusiness($business)->active()->create();
        $customer = $this->createCustomer();
        $membership = Membership::factory()->forBusiness($business)->forCustomer($customer)->create();

        $wallet = app(StampWalletService::class)->walletFor($business, $membership, $program);

        app(StampWalletService::class)->post($wallet, LedgerEntryType::Earn, 2, [
            'idempotency_key' => 'seed:'.Str::uuid()->toString(),
            'expires_at' => now()->addDays(30),
        ]);
        app(StampWalletService::class)->post($wallet, LedgerEntryType::Earn, 2, [
            'idempotency_key' => 'seed:'.Str::uuid()->toString(),
            'expires_at' => now()->addDays(7),
        ]);

        $nextExpiry = $wallet->nextExpiry();

        $this->assertNotNull($nextExpiry);
        $this->assertTrue($nextExpiry->isSameDay(now()->addDays(7)));
    }

    public function test_wallet_without_expiring_stamps_returns_null(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = LoyaltyProgram::factory()->forBusiness($business)->active()->create();
        $customer = $this->createCustomer();
        $membership = Membership::factory()->forBusiness($business)->forCustomer($customer)->create();

        $wallet = app(StampWalletService::class)->walletFor($business, $membership, $program);

        $this->assertNull($wallet->nextExpiry());
    }

    public function test_reward_catalog_renders_stamp_progress(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = LoyaltyProgram::factory()->forBusiness($business)->active()->create();
        $customer = $this->createCustomer();
        $membership = Membership::factory()->forBusiness($business)->forCustomer($customer)->create();

        LoyaltyReward::factory()
            ->forProgram($program)
            ->active()
            ->create(['name' => 'Kopi gratis', 'stamp_cost' => 10, 'stock_quantity' => 5]);

        $wallet = app(StampWalletService::class)->walletFor($business, $membership, $program);
        app(StampWalletService::class)->post($wallet, LedgerEntryType::Earn, 5, [
            'idempotency_key' => 'seed:'.Str::uuid()->toString(),
        ]);

        $this->actingAs($customer);

        Volt::test('membership.rewards', ['membership' => $membership])
            ->assertSee('Kopi gratis')
            ->assertSee('Progres stamp');
    }
}
