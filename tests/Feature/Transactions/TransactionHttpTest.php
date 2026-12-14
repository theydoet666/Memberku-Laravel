<?php

namespace Tests\Feature\Transactions;

use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Transactions\Enums\TransactionStatus;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyStampRule;
use App\Models\Membership;
use App\Models\StampLedger;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class TransactionHttpTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private function contextFor($business, $user): BusinessContext
    {
        return new BusinessContext(
            $business,
            $business->businessUsers()->where('user_id', $user->getKey())->firstOrFail(),
        );
    }

    private function activeProgram(Membership $membership): LoyaltyProgram
    {
        $program = LoyaltyProgram::factory()
            ->forBusiness($membership->business)
            ->active()
            ->create();

        LoyaltyStampRule::factory()->forProgram($program)->create(['stamps_per_transaction' => 1]);

        return $program;
    }

    private function itemData(): array
    {
        return [
            [
                'item_code' => 'KOPI',
                'item_name' => 'Kopi susu',
                'item_type' => 'product',
                'quantity' => '2',
                'unit_price' => '25000',
            ],
        ];
    }

    public function test_guests_are_redirected_from_transactions(): void
    {
        $business = $this->createBusiness();

        $this->get(route('business.transactions.index', $business))
            ->assertRedirect(route('login'));
    }

    public function test_customer_without_staff_role_cannot_open_transactions(): void
    {
        $business = $this->createBusiness();
        $customer = $this->createCustomer();

        $this->actingAs($customer)
            ->get(route('business.transactions.index', $business))
            ->assertForbidden();
    }

    public function test_owner_sees_only_own_business_transactions(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $membership = Membership::factory()->forBusiness($business)->create();

        $transaction = Transaction::factory()->forMembership($membership)->create([
            'transaction_number' => 'TRX-OWN-001',
        ]);

        $otherBusiness = $this->createBusiness();
        $otherMembership = Membership::factory()->forBusiness($otherBusiness)->create();
        Transaction::factory()->forMembership($otherMembership)->create([
            'transaction_number' => 'TRX-FOREIGN-001',
        ]);

        $this->actingAs($owner)
            ->get(route('business.transactions.index', $business))
            ->assertOk()
            ->assertSee($transaction->transaction_number)
            ->assertDontSee('TRX-FOREIGN-001');
    }

    public function test_foreign_transaction_returns_not_found(): void
    {
        $ownerA = $this->createCustomer();
        $businessA = $this->createBusinessFor($ownerA);

        $ownerB = $this->createCustomer();
        $businessB = $this->createBusinessFor($ownerB);
        $membershipB = Membership::factory()->forBusiness($businessB)->create();
        $foreign = Transaction::factory()->forMembership($membershipB)->create();

        $this->actingAs($ownerA)
            ->get(route('business.transactions.show', [$businessA, $foreign]))
            ->assertNotFound();
    }

    public function test_staff_can_create_and_complete_transaction(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $staff = $this->createCustomer();
        $this->addMember($business, $staff, BusinessRole::Staff);

        $customer = $this->createCustomer();
        $membership = Membership::factory()->forBusiness($business)->forCustomer($customer)->create();
        $this->activeProgram($membership);

        $this->actingAs($staff);

        Volt::test('transactions.create', [
            'business' => $business,
            'context' => $this->contextFor($business, $staff),
        ])
            ->set('membershipId', (string) $membership->getKey())
            ->set('items', $this->itemData())
            ->call('saveAndComplete')
            ->assertHasNoErrors();

        $transaction = Transaction::query()->firstOrFail();

        $this->assertSame(TransactionStatus::Completed, $transaction->status);
        $this->assertSame('50000.00', $transaction->total_amount);
        $this->assertSame(1, StampLedger::query()->count());
    }

    public function test_staff_cannot_void_a_transaction(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $staff = $this->createCustomer();
        $this->addMember($business, $staff, BusinessRole::Staff);

        $membership = Membership::factory()->forBusiness($business)->create();
        $this->activeProgram($membership);
        $transaction = Transaction::factory()->forMembership($membership)->completed()->create();

        $this->actingAs($staff);

        Volt::test('transactions.show', [
            'business' => $business,
            'transaction' => $transaction,
            'context' => $this->contextFor($business, $staff),
        ])
            ->assertDontSee('Void transaksi')
            ->assertDontSee('Catat refund');

        $this->assertSame(TransactionStatus::Completed, $transaction->refresh()->status);
    }

    public function test_customer_can_only_see_own_history(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $customer = $this->createCustomer();
        $membership = Membership::factory()->forBusiness($business)->forCustomer($customer)->create();
        $membership->load('business');

        Transaction::factory()->forMembership($membership)->create([
            'transaction_number' => 'TRX-HISTORY-001',
        ]);

        $this->actingAs($customer)
            ->get(route('membership.history', $membership))
            ->assertOk()
            ->assertSee('TRX-HISTORY-001');

        $otherCustomer = $this->createCustomer();

        $this->actingAs($otherCustomer)
            ->get(route('membership.history', $membership))
            ->assertNotFound();
    }

    public function test_create_validation_errors_are_shown(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $membership = Membership::factory()->forBusiness($business)->create();

        $this->actingAs($owner);

        Volt::test('transactions.create', [
            'business' => $business,
            'context' => $this->contextFor($business, $owner),
        ])
            ->set('membershipId', (string) $membership->getKey())
            ->set('items', [[
                'item_code' => '',
                'item_name' => '',
                'item_type' => 'product',
                'quantity' => '1',
                'unit_price' => '0',
            ]])
            ->call('saveDraft')
            ->assertHasErrors();

        $this->assertSame(0, Transaction::query()->count());
    }
}
