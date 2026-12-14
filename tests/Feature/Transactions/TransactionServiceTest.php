<?php

namespace Tests\Feature\Transactions;

use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Transactions\Enums\TransactionStatus;
use App\Domain\Transactions\Exceptions\ReversalRequiresReviewException;
use App\Domain\Transactions\TransactionService;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyStampRule;
use App\Models\Membership;
use App\Models\StampLedger;
use App\Models\Transaction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class TransactionServiceTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private function service(): TransactionService
    {
        return app(TransactionService::class);
    }

    private function activeProgram(Membership $membership, array $attributes = []): LoyaltyProgram
    {
        $program = LoyaltyProgram::factory()
            ->forBusiness($membership->business)
            ->active()
            ->create($attributes);

        LoyaltyStampRule::factory()
            ->forProgram($program)
            ->create(['stamps_per_transaction' => 1]);

        return $program;
    }

    private function data(array $overrides = []): array
    {
        return array_merge([
            'items' => [
                [
                    'item_code' => 'KOPI',
                    'item_name' => 'Kopi susu',
                    'item_type' => 'product',
                    'quantity' => 2,
                    'unit_price' => 25000,
                ],
            ],
        ], $overrides);
    }

    public function test_draft_does_not_award_stamps(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $membership = Membership::factory()->forBusiness($business)->create();
        $this->activeProgram($membership);

        $transaction = $this->service()->createDraft($business, $membership, $this->data(), $owner);

        $this->assertSame(TransactionStatus::Draft, $transaction->status);
        $this->assertSame('50000.00', $transaction->total_amount);
        $this->assertSame(0, StampLedger::query()->count());
        $this->assertStringStartsWith('TRX-', $transaction->transaction_number);
    }

    public function test_complete_awards_stamps_per_transaction_and_records_snapshot(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $membership = Membership::factory()->forBusiness($business)->create();
        $program = $this->activeProgram($membership);

        $transaction = $this->service()->createDraft($business, $membership, $this->data(), $owner);
        $completed = $this->service()->complete($business, $transaction, $owner);

        $this->assertSame(TransactionStatus::Completed, $completed->status);
        $this->assertNotNull($completed->completed_at);
        $this->assertSame($program->getKey(), $completed->rule_snapshot['programs'][0]['program_id']);
        $this->assertSame(1, $completed->rule_snapshot['programs'][0]['evaluation']['stamps']);

        $ledger = StampLedger::query()->firstOrFail();
        $this->assertSame(LedgerEntryType::Earn, $ledger->entry_type);
        $this->assertSame(1, $ledger->stamps_delta);
        $this->assertSame('1', (string) $ledger->wallet->balance_stamps);
    }

    public function test_amount_threshold_rule_is_evaluated_server_side(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $membership = Membership::factory()->forBusiness($business)->create();

        $program = LoyaltyProgram::factory()->forBusiness($business)->active()->create();
        LoyaltyStampRule::factory()->forProgram($program)->amountThreshold('25000', 2)->create();

        $transaction = $this->service()->createDraft($business, $membership, $this->data(), $owner);
        $this->service()->complete($business, $transaction, $owner);

        $this->assertSame(4, (int) StampLedger::query()->sum('stamps_delta'));
    }

    public function test_item_based_rule_uses_transaction_items(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $membership = Membership::factory()->forBusiness($business)->create();

        $program = LoyaltyProgram::factory()->forBusiness($business)->active()->create();
        LoyaltyStampRule::factory()->forProgram($program)->itemBased([
            ['code' => 'KOPI', 'name' => 'Kopi', 'stamps' => 2, 'basis' => 'quantity'],
        ])->create();

        $transaction = $this->service()->createDraft($business, $membership, $this->data(), $owner);
        $this->service()->complete($business, $transaction, $owner);

        $this->assertSame(4, (int) StampLedger::query()->sum('stamps_delta'));
    }

    public function test_double_complete_is_idempotent(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $membership = Membership::factory()->forBusiness($business)->create();
        $this->activeProgram($membership);

        $transaction = $this->service()->createDraft($business, $membership, $this->data(), $owner);

        $this->service()->complete($business, $transaction, $owner, 'complete-key');
        $this->service()->complete($business, $transaction, $owner, 'complete-key');
        $this->service()->complete($business, $transaction, $owner, 'complete-key-2');

        $this->assertSame(1, StampLedger::query()->count());
        $this->assertSame(1, (int) StampLedger::query()->sum('stamps_delta'));
    }

    public function test_create_is_idempotent_for_same_key_and_payload(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $membership = Membership::factory()->forBusiness($business)->create();

        $first = $this->service()->createDraft($business, $membership, $this->data(), $owner, 'create-key');
        $second = $this->service()->createDraft($business, $membership, $this->data(), $owner, 'create-key');

        $this->assertTrue($first->is($second));
        $this->assertSame(1, Transaction::query()->count());
    }

    public function test_create_rejects_reused_key_with_different_payload(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $membership = Membership::factory()->forBusiness($business)->create();

        $this->service()->createDraft($business, $membership, $this->data(), $owner, 'create-key');

        $this->expectException(ValidationException::class);

        $this->service()->createDraft($business, $membership, $this->data([
            'items' => [[
                'item_name' => 'Teh',
                'quantity' => 1,
                'unit_price' => 10000,
            ]],
        ]), $owner, 'create-key');
    }

    public function test_void_reverses_remaining_stamps(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $membership = Membership::factory()->forBusiness($business)->create();
        $this->activeProgram($membership);

        $transaction = $this->service()->createDraft($business, $membership, $this->data(), $owner);
        $this->service()->complete($business, $transaction, $owner);

        $voided = $this->service()->void($business, $transaction, $owner, 'Salah input');

        $this->assertSame(TransactionStatus::Voided, $voided->status);
        $this->assertSame(1, $voided->reversed_stamps);
        $this->assertSame(0, $voided->membership->loyaltyWallets()->firstOrFail()->balance_stamps);
        $this->assertSame(2, StampLedger::query()->count());
        $this->assertSame(-1, (int) StampLedger::query()
            ->where('entry_type', LedgerEntryType::Reversal->value)
            ->sum('stamps_delta'));
    }

    public function test_partial_refund_reverses_proportionally_and_cumulatively(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $membership = Membership::factory()->forBusiness($business)->create();

        $program = $this->activeProgram($membership, ['max_stamps_per_transaction' => null]);
        LoyaltyStampRule::factory()->forProgram($program)->create([
            'name' => 'Kelipatan',
            'rule_type' => 'amount_threshold',
            'amount_step' => '25000',
            'stamps_per_step' => 1,
            'stamps_per_transaction' => null,
        ]);

        $transaction = $this->service()->createDraft($business, $membership, $this->data(), $owner);
        $this->service()->complete($business, $transaction, $owner);

        // 50.000 / 25.000 = 2 stamps.
        $this->assertSame(2, (int) StampLedger::query()->sum('stamps_delta'));

        $first = $this->service()->refund($business, $transaction, $owner, '25000', 'Refund sebagian');
        $this->assertSame(TransactionStatus::PartiallyRefunded, $first->status);
        $this->assertSame(1, $first->reversed_stamps);
        $this->assertSame('25000.00', $first->refunded_amount);

        $second = $this->service()->refund($business, $transaction, $owner, '25000', 'Refund sisa');
        $this->assertSame(TransactionStatus::Refunded, $second->status);
        $this->assertSame(2, $second->reversed_stamps);
        $this->assertSame(0, $second->membership->loyaltyWallets()->firstOrFail()->balance_stamps);
    }

    public function test_reversal_is_blocked_when_stamps_were_already_adjusted(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $membership = Membership::factory()->forBusiness($business)->create();
        $program = $this->activeProgram($membership);

        $transaction = $this->service()->createDraft($business, $membership, $this->data(), $owner);
        $this->service()->complete($business, $transaction, $owner);

        $this->service()->adjustStamps($business, $membership, $program, -1, 'Koreksi', $owner);

        $this->expectException(ReversalRequiresReviewException::class);

        $this->service()->void($business, $transaction, $owner, 'Batal');
    }

    public function test_adjustment_requires_reason_and_cannot_make_balance_negative(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $membership = Membership::factory()->forBusiness($business)->create();
        $program = $this->activeProgram($membership);

        try {
            $this->service()->adjustStamps($business, $membership, $program, 1, '   ', $owner);
            $this->fail('Reason should be required.');
        } catch (ValidationException) {
            // expected
        }

        $this->expectException(ValidationException::class);
        $this->service()->adjustStamps($business, $membership, $program, -1, 'Koreksi', $owner);
    }

    public function test_transaction_numbers_are_sequential_per_business(): void
    {
        $ownerA = $this->createCustomer();
        $businessA = $this->createBusinessFor($ownerA);
        $membershipA = Membership::factory()->forBusiness($businessA)->create();

        $ownerB = $this->createCustomer();
        $businessB = $this->createBusinessFor($ownerB);
        $membershipB = Membership::factory()->forBusiness($businessB)->create();

        $first = $this->service()->createDraft($businessA, $membershipA, $this->data(), $ownerA);
        $second = $this->service()->createDraft($businessA, $membershipA, $this->data(), $ownerA);
        $other = $this->service()->createDraft($businessB, $membershipB, $this->data(), $ownerB);

        $this->assertSame('TRX-000001', $first->transaction_number);
        $this->assertSame('TRX-000002', $second->transaction_number);
        $this->assertSame('TRX-000001', $other->transaction_number);
    }

    public function test_transaction_belongs_to_tenant(): void
    {
        $ownerA = $this->createCustomer();
        $businessA = $this->createBusinessFor($ownerA);
        $membershipA = Membership::factory()->forBusiness($businessA)->create();

        $ownerB = $this->createCustomer();
        $businessB = $this->createBusinessFor($ownerB);

        $transaction = $this->service()->createDraft($businessA, $membershipA, $this->data(), $ownerA);

        $this->expectException(ValidationException::class);

        $this->service()->complete($businessB, $transaction, $ownerB);
    }

    public function test_only_owner_permission_can_void(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $membership = Membership::factory()->forBusiness($business)->create();
        $this->activeProgram($membership);

        $staff = $this->createCustomer();
        $this->addMember($business, $staff);

        $transaction = $this->service()->createDraft($business, $membership, $this->data(), $owner);
        $this->service()->complete($business, $transaction, $owner);

        $this->expectException(AuthorizationException::class);

        $this->service()->void($business, $transaction, $staff, 'Batal');
    }
}
