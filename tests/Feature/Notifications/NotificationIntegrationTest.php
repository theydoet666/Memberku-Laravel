<?php

namespace Tests\Feature\Notifications;

use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Loyalty\StampExpiryService;
use App\Domain\Loyalty\StampWalletService;
use App\Domain\Membership\Enums\MembershipStatus;
use App\Domain\Membership\MembershipService;
use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Rewards\RedemptionService;
use App\Domain\Transactions\TransactionService;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyStampRule;
use App\Models\Membership;
use App\Models\Notification;
use App\Notifications\CustomerNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class NotificationIntegrationTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function setupBusinessWithProgram(): array
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = LoyaltyProgram::factory()->forBusiness($business)->active()->create();

        $customer = $this->createCustomer();
        $membership = Membership::factory()
            ->forBusiness($business)
            ->forCustomer($customer)
            ->create();

        return compact('owner', 'business', 'program', 'customer', 'membership');
    }

    public function test_transaction_completion_notifies_the_customer(): void
    {
        NotificationFacade::fake();

        ['owner' => $owner, 'business' => $business, 'program' => $program, 'customer' => $customer, 'membership' => $membership] = $this->setupBusinessWithProgram();

        LoyaltyStampRule::factory()->forProgram($program)->create(['stamps_per_transaction' => 2]);

        $transaction = app(TransactionService::class)->createDraft($business, $membership, [
            'items' => [
                ['item_code' => 'KOPI', 'item_name' => 'Kopi', 'item_type' => 'product', 'quantity' => 1, 'unit_price' => 20000],
            ],
        ], $owner);

        app(TransactionService::class)->complete($business, $transaction, $owner);

        NotificationFacade::assertSentTo($customer, CustomerNotification::class);

        $this->assertSame(
            1,
            Notification::query()->where('user_id', $customer->getKey())->where('type', NotificationType::TransactionCompleted->value)->count(),
        );
    }

    public function test_membership_status_change_notifies_the_customer(): void
    {
        NotificationFacade::fake();

        ['owner' => $owner, 'business' => $business, 'customer' => $customer, 'membership' => $membership] = $this->setupBusinessWithProgram();

        app(MembershipService::class)->changeStatus(
            $business,
            $membership,
            MembershipStatus::Suspended,
            $owner,
            'Alasan pengujian.',
        );

        NotificationFacade::assertSentTo($customer, CustomerNotification::class);

        $this->assertSame(
            1,
            Notification::query()->where('user_id', $customer->getKey())->where('type', NotificationType::MembershipStatusChanged->value)->count(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function setupReward(): array
    {
        ['owner' => $owner, 'business' => $business, 'program' => $program, 'customer' => $customer, 'membership' => $membership] = $this->setupBusinessWithProgram();

        $reward = LoyaltyReward::factory()
            ->forProgram($program)
            ->active()
            ->create(['stamp_cost' => 5, 'stock_quantity' => 10]);

        $wallet = app(StampWalletService::class)->walletFor($business, $membership, $program);
        app(StampWalletService::class)->post($wallet, LedgerEntryType::Earn, 12, [
            'idempotency_key' => 'seed:'.Str::uuid()->toString(),
        ]);

        return compact('owner', 'business', 'program', 'reward', 'customer', 'membership');
    }

    public function test_redemption_confirmed_notifies_the_customer(): void
    {
        NotificationFacade::fake();

        ['owner' => $owner, 'business' => $business, 'reward' => $reward, 'customer' => $customer, 'membership' => $membership] = $this->setupReward();

        app(RedemptionService::class)->staffRedeem($business, $membership, $reward, $owner);

        NotificationFacade::assertSentTo($customer, CustomerNotification::class);

        $this->assertSame(
            1,
            Notification::query()->where('user_id', $customer->getKey())->where('type', NotificationType::RedemptionConfirmed->value)->count(),
        );
    }

    public function test_redemption_fulfilled_notifies_the_customer(): void
    {
        NotificationFacade::fake();

        ['owner' => $owner, 'business' => $business, 'reward' => $reward, 'customer' => $customer, 'membership' => $membership] = $this->setupReward();

        $redemption = app(RedemptionService::class)->staffRedeem($business, $membership, $reward, $owner);
        app(RedemptionService::class)->fulfill($business, $redemption, $owner);

        NotificationFacade::assertSentTo($customer, CustomerNotification::class);

        $this->assertSame(
            1,
            Notification::query()->where('user_id', $customer->getKey())->where('type', NotificationType::RedemptionFulfilled->value)->count(),
        );
    }

    public function test_redemption_cancelled_notifies_the_customer(): void
    {
        NotificationFacade::fake();

        ['owner' => $owner, 'business' => $business, 'reward' => $reward, 'customer' => $customer, 'membership' => $membership] = $this->setupReward();

        $redemption = app(RedemptionService::class)->staffRedeem($business, $membership, $reward, $owner);
        app(RedemptionService::class)->cancel($business, $redemption, $owner, 'Salah input.');

        NotificationFacade::assertSentTo($customer, CustomerNotification::class);

        $this->assertSame(
            1,
            Notification::query()->where('user_id', $customer->getKey())->where('type', NotificationType::RedemptionCancelled->value)->count(),
        );
    }

    public function test_stamps_expired_notifies_the_customer(): void
    {
        NotificationFacade::fake();

        ['business' => $business, 'program' => $program, 'customer' => $customer, 'membership' => $membership] = $this->setupBusinessWithProgram();

        $wallet = app(StampWalletService::class)->walletFor($business, $membership, $program);
        app(StampWalletService::class)->post($wallet, LedgerEntryType::Earn, 3, [
            'idempotency_key' => 'seed:'.Str::uuid()->toString(),
            'expires_at' => now()->subDay(),
        ]);

        app(StampExpiryService::class)->expireDue();

        NotificationFacade::assertSentTo($customer, CustomerNotification::class);

        $this->assertSame(
            1,
            Notification::query()->where('user_id', $customer->getKey())->where('type', NotificationType::StampsExpired->value)->count(),
        );
    }
}
