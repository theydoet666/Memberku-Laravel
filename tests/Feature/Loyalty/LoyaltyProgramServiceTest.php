<?php

namespace Tests\Feature\Loyalty;

use App\Domain\Loyalty\Enums\ProgramStatus;
use App\Domain\Loyalty\LoyaltyProgramService;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Models\ActivityLog;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramVersion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class LoyaltyProgramServiceTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private function service(): LoyaltyProgramService
    {
        return app(LoyaltyProgramService::class);
    }

    public function test_create_stores_a_draft_with_initial_version_and_audit(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $program = $this->service()->create($business, [
            'name' => 'Stamp Kopi Nusantara',
            'description' => 'Satu stamp per transaksi.',
        ], $owner);

        $this->assertSame(ProgramStatus::Draft, $program->status);
        $this->assertSame(1, $program->current_version);
        $this->assertSame(1, $program->versions()->count());

        $version = $program->versions()->first();
        $this->assertSame(1, $version->version_number);
        $this->assertSame([], $version->snapshot['rules']);

        $this->assertTrue(ActivityLog::query()
            ->where('business_id', $business->getKey())
            ->where('action', 'loyalty.program_created')
            ->exists());
    }

    public function test_expiry_days_mode_requires_days(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $this->expectException(ValidationException::class);

        $this->service()->create($business, [
            'name' => 'Stamp Expired',
            'expiry_mode' => 'days_after_earned',
        ], $owner);
    }

    public function test_end_date_must_be_after_start_date(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $this->expectException(ValidationException::class);

        $this->service()->create($business, [
            'name' => 'Stamp Periode',
            'starts_at' => '2026-02-01 10:00',
            'ends_at' => '2026-01-01 10:00',
        ], $owner);
    }

    public function test_activation_requires_an_active_rule(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $program = $this->service()->create($business, ['name' => 'Tanpa Aturan'], $owner);

        $this->expectException(ValidationException::class);

        $this->service()->changeStatus($business, $program, ProgramStatus::Active, $owner);
    }

    public function test_activation_creates_a_new_version(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $program = $this->service()->create($business, ['name' => 'Stamp Kopi'], $owner);
        $this->service()->addRule($business, $program, [
            'name' => 'Satu stamp per transaksi',
            'rule_type' => 'per_transaction',
            'stamps_per_transaction' => 1,
        ], $owner);

        $activated = $this->service()->changeStatus($business, $program, ProgramStatus::Active, $owner);

        $this->assertSame(ProgramStatus::Active, $activated->status);
        $this->assertSame(2, $activated->current_version);
        $this->assertSame(2, $activated->versions()->count());
        $this->assertCount(1, $activated->versions()->first()->snapshot['rules']);
    }

    public function test_editing_an_active_program_creates_a_new_version(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $program = $this->service()->create($business, ['name' => 'Stamp Kopi'], $owner);
        $this->service()->addRule($business, $program, [
            'name' => 'Stamp dasar',
            'rule_type' => 'per_transaction',
            'stamps_per_transaction' => 1,
        ], $owner);
        $program = $this->service()->changeStatus($business, $program, ProgramStatus::Active, $owner);

        $updated = $this->service()->update($business, $program, ['name' => 'Stamp Kopi Baru'], $owner);

        $this->assertSame('Stamp Kopi Baru', $updated->name);
        $this->assertSame(3, $updated->current_version);
        $this->assertSame('Stamp Kopi Baru', $updated->versions()->first()->snapshot['program']['name']);
    }

    public function test_editing_a_draft_does_not_create_a_version(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $program = $this->service()->create($business, ['name' => 'Stamp Kopi'], $owner);
        $updated = $this->service()->update($business, $program, ['name' => 'Stamp Kopi Draf'], $owner);

        $this->assertSame(1, $updated->current_version);
        $this->assertSame(1, LoyaltyProgramVersion::query()->count());
    }

    public function test_overlapping_program_with_same_priority_is_rejected(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $first = $this->service()->create($business, ['name' => 'Program A', 'priority' => 10], $owner);
        $this->service()->addRule($business, $first, $this->perTransactionRule(), $owner);
        $this->service()->changeStatus($business, $first, ProgramStatus::Active, $owner);

        $second = $this->service()->create($business, ['name' => 'Program B', 'priority' => 10], $owner);
        $this->service()->addRule($business, $second, $this->perTransactionRule(), $owner);

        try {
            $this->service()->changeStatus($business, $second, ProgramStatus::Active, $owner);
            $this->fail('Overlapping programs with the same priority must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }
    }

    public function test_overlapping_program_with_different_stacking_mode_is_rejected(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $first = $this->service()->create($business, ['name' => 'Program A', 'priority' => 10], $owner);
        $this->service()->addRule($business, $first, $this->perTransactionRule(), $owner);
        $this->service()->changeStatus($business, $first, ProgramStatus::Active, $owner);

        $second = $this->service()->create($business, [
            'name' => 'Program B',
            'priority' => 20,
            'stacking_mode' => 'sum',
        ], $owner);
        $this->service()->addRule($business, $second, $this->perTransactionRule(), $owner);

        $this->expectException(ValidationException::class);

        $this->service()->changeStatus($business, $second, ProgramStatus::Active, $owner);
    }

    public function test_overlapping_program_with_unique_priority_and_same_mode_is_allowed(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $first = $this->service()->create($business, ['name' => 'Program A', 'priority' => 10], $owner);
        $this->service()->addRule($business, $first, $this->perTransactionRule(), $owner);
        $this->service()->changeStatus($business, $first, ProgramStatus::Active, $owner);

        $second = $this->service()->create($business, ['name' => 'Program B', 'priority' => 20], $owner);
        $this->service()->addRule($business, $second, $this->perTransactionRule(), $owner);

        $activated = $this->service()->changeStatus($business, $second, ProgramStatus::Active, $owner);

        $this->assertSame(ProgramStatus::Active, $activated->status);
    }

    public function test_priority_stacking_requires_unique_rule_priorities(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $program = $this->service()->create($business, [
            'name' => 'Program Prioritas',
            'stacking_mode' => 'priority',
        ], $owner);

        $this->service()->addRule($business, $program, [
            ...$this->perTransactionRule(),
            'priority' => 10,
        ], $owner);
        $this->service()->addRule($business, $program, [
            ...$this->perTransactionRule(),
            'priority' => 10,
        ], $owner);

        $this->expectException(ValidationException::class);

        $this->service()->changeStatus($business, $program, ProgramStatus::Active, $owner);
    }

    public function test_rule_type_specific_fields_are_validated(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $program = $this->service()->create($business, ['name' => 'Program'], $owner);

        $this->expectException(ValidationException::class);

        $this->service()->addRule($business, $program, [
            'name' => 'Tanpa langkah',
            'rule_type' => 'amount_threshold',
        ], $owner);
    }

    public function test_item_based_rule_requires_at_least_one_item(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $program = $this->service()->create($business, ['name' => 'Program'], $owner);

        $this->expectException(ValidationException::class);

        $this->service()->addRule($business, $program, [
            'name' => 'Tanpa item',
            'rule_type' => 'item_based',
            'items' => [],
        ], $owner);
    }

    public function test_rule_version_increments_on_update(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $program = $this->service()->create($business, ['name' => 'Program'], $owner);
        $rule = $this->service()->addRule($business, $program, $this->perTransactionRule(), $owner);

        $updated = $this->service()->updateRule($business, $program, $rule, [
            'stamps_per_transaction' => 2,
        ], $owner);

        $this->assertSame(2, $updated->version);
        $this->assertSame(2, $updated->stamps_per_transaction);
    }

    public function test_ended_program_is_locked(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $program = $this->service()->create($business, ['name' => 'Program'], $owner);
        $this->service()->addRule($business, $program, $this->perTransactionRule(), $owner);
        $program = $this->service()->changeStatus($business, $program, ProgramStatus::Active, $owner);
        $program = $this->service()->changeStatus($business, $program, ProgramStatus::Ended, $owner);

        $this->expectException(ValidationException::class);

        $this->service()->update($business, $program, ['name' => 'Tidak boleh'], $owner);
    }

    public function test_paused_program_can_be_resumed(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $program = $this->service()->create($business, ['name' => 'Program'], $owner);
        $this->service()->addRule($business, $program, $this->perTransactionRule(), $owner);
        $program = $this->service()->changeStatus($business, $program, ProgramStatus::Active, $owner);
        $program = $this->service()->changeStatus($business, $program, ProgramStatus::Paused, $owner);

        $resumed = $this->service()->changeStatus($business, $program, ProgramStatus::Active, $owner);

        $this->assertSame(ProgramStatus::Active, $resumed->status);
    }

    public function test_only_draft_program_can_be_deleted(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $draft = $this->service()->create($business, ['name' => 'Draf'], $owner);
        $this->service()->delete($business, $draft, $owner);

        $this->assertDatabaseMissing('loyalty_programs', ['id' => $draft->getKey()]);

        $active = $this->service()->create($business, ['name' => 'Aktif'], $owner);
        $this->service()->addRule($business, $active, $this->perTransactionRule(), $owner);
        $active = $this->service()->changeStatus($business, $active, ProgramStatus::Active, $owner);

        $this->expectException(ValidationException::class);

        $this->service()->delete($business, $active, $owner);
    }

    public function test_cross_tenant_program_cannot_be_updated(): void
    {
        $owner = $this->createCustomer();
        $businessA = $this->createBusinessFor($owner);
        $ownerB = $this->createCustomer();
        $businessB = $this->createBusinessFor($ownerB);

        $foreign = $this->service()->create($businessB, ['name' => 'Program B'], $ownerB);

        $this->expectException(ValidationException::class);

        $this->service()->update($businessA, $foreign, ['name' => 'Hijack'], $owner);
    }

    public function test_staff_without_manage_permission_cannot_create_program(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $staff = $this->createCustomer();
        $this->addMember($business, $staff, BusinessRole::Staff);

        $this->expectException(AuthorizationException::class);

        $this->service()->create($business, ['name' => 'Program Staff'], $staff);
    }

    public function test_manager_can_manage_programs(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $manager = $this->createCustomer();
        $this->addMember($business, $manager, BusinessRole::Manager);

        $program = $this->service()->create($business, ['name' => 'Program Manager'], $manager);

        $this->assertInstanceOf(LoyaltyProgram::class, $program);
    }

    public function test_rules_are_scoped_to_their_program(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $programA = $this->service()->create($business, ['name' => 'A'], $owner);
        $programB = $this->service()->create($business, ['name' => 'B'], $owner);

        $rule = $this->service()->addRule($business, $programA, $this->perTransactionRule(), $owner);

        $this->expectException(ValidationException::class);

        $this->service()->updateRule($business, $programB, $rule, ['stamps_per_transaction' => 3], $owner);
    }

    /**
     * @return array<string, mixed>
     */
    private function perTransactionRule(): array
    {
        return [
            'name' => 'Stamp dasar',
            'rule_type' => 'per_transaction',
            'stamps_per_transaction' => 1,
        ];
    }
}
