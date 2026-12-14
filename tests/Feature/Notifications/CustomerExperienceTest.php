<?php

namespace Tests\Feature\Notifications;

use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Loyalty\StampWalletService;
use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Rewards\Enums\RedemptionStatus;
use App\Domain\Rewards\RedemptionService;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\Membership;
use App\Models\Notification;
use App\Notifications\CustomerNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class CustomerExperienceTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_dashboard_lists_memberships_across_businesses_with_business_name(): void
    {
        $customer = $this->createCustomer();

        $ownerA = $this->createCustomer();
        $businessA = $this->createBusinessFor($ownerA, ['name' => 'Kedai Kopi A']);
        $ownerB = $this->createCustomer();
        $businessB = $this->createBusinessFor($ownerB, ['name' => 'Barbershop B']);

        Membership::factory()->forBusiness($businessA)->forCustomer($customer)->create();
        Membership::factory()->forBusiness($businessB)->forCustomer($customer)->create();

        $this->actingAs($customer)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Kedai Kopi A')
            ->assertSee('Barbershop B');
    }

    public function test_stamp_balances_are_per_business_not_global(): void
    {
        $customer = $this->createCustomer();

        $ownerA = $this->createCustomer();
        $businessA = $this->createBusinessFor($ownerA, ['name' => 'Kedai Kopi A']);
        $ownerB = $this->createCustomer();
        $businessB = $this->createBusinessFor($ownerB, ['name' => 'Barbershop B']);

        $programA = LoyaltyProgram::factory()->forBusiness($businessA)->active()->create();
        $programB = LoyaltyProgram::factory()->forBusiness($businessB)->active()->create();

        $membershipA = Membership::factory()->forBusiness($businessA)->forCustomer($customer)->create();
        $membershipB = Membership::factory()->forBusiness($businessB)->forCustomer($customer)->create();

        $walletA = app(StampWalletService::class)->walletFor($businessA, $membershipA, $programA);
        app(StampWalletService::class)->post($walletA, LedgerEntryType::Earn, 5, [
            'idempotency_key' => 'a:'.Str::uuid()->toString(),
        ]);

        // Business B has no stamps at all.
        $walletB = app(StampWalletService::class)->walletFor($businessB, $membershipB, $programB);

        $this->assertSame(5, (int) $walletA->fresh()->balance_stamps);
        $this->assertSame(0, (int) $walletB->fresh()->balance_stamps);
    }

    public function test_redemption_flow_end_to_end_notifies_the_customer(): void
    {
        NotificationFacade::fake();

        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = LoyaltyProgram::factory()->forBusiness($business)->active()->create();
        $customer = $this->createCustomer();
        $membership = Membership::factory()->forBusiness($business)->forCustomer($customer)->create();

        $reward = LoyaltyReward::factory()
            ->forProgram($program)
            ->active()
            ->create(['stamp_cost' => 5, 'stock_quantity' => 10]);

        $wallet = app(StampWalletService::class)->walletFor($business, $membership, $program);
        app(StampWalletService::class)->post($wallet, LedgerEntryType::Earn, 12, [
            'idempotency_key' => 'seed:'.Str::uuid()->toString(),
        ]);

        $service = app(RedemptionService::class);

        // 1. Customer requests a QR token.
        $result = $service->request($business, $membership, $reward, $customer);

        $this->assertNotNull($result['raw_token']);
        $this->assertSame(RedemptionStatus::Pending, $result['redemption']->status);
        $this->assertSame(12, (int) $wallet->fresh()->balance_stamps);

        // 2. Staff scans and confirms the token.
        $staff = $this->createCustomer();
        $this->addMember($business, $staff, BusinessRole::Staff);

        $confirmed = $service->confirmByToken($business, $result['raw_token'], $staff);

        $this->assertSame(RedemptionStatus::Confirmed, $confirmed->status);
        $this->assertSame(7, (int) $wallet->fresh()->balance_stamps);

        // 3. The customer is notified about the confirmation.
        NotificationFacade::assertSentTo($customer, CustomerNotification::class);

        $this->assertSame(
            1,
            Notification::query()->where('user_id', $customer->getKey())->where('type', NotificationType::RedemptionConfirmed->value)->count(),
        );
    }
}
