<?php

namespace Tests\Feature\Loyalty;

use App\Domain\Loyalty\Enums\ProgramStatus;
use App\Domain\Loyalty\LoyaltyProgramService;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class LoyaltyHttpTest extends TestCase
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

    public function test_guests_are_redirected_from_loyalty_pages(): void
    {
        $business = $this->createBusiness();

        $this->get(route('business.loyalty.index', $business))->assertRedirect(route('login'));
    }

    public function test_customer_without_staff_role_cannot_open_loyalty_page(): void
    {
        $business = $this->createBusiness();
        $customer = $this->createCustomer();

        $this->actingAs($customer)
            ->get(route('business.loyalty.index', $business))
            ->assertForbidden();
    }

    public function test_owner_sees_programs_only_for_their_business(): void
    {
        $owner = $this->createCustomer();
        $businessA = $this->createBusinessFor($owner);
        $programA = LoyaltyProgram::factory()->forBusiness($businessA)->create(['name' => 'Stamp Kopi A']);

        $businessB = $this->createBusiness();
        LoyaltyProgram::factory()->forBusiness($businessB)->create(['name' => 'Stamp Barber B']);

        $this->actingAs($owner)
            ->get(route('business.loyalty.index', $businessA))
            ->assertOk()
            ->assertSee('Stamp Kopi A')
            ->assertDontSee('Stamp Barber B')
            ->assertSee('Program baru');
    }

    public function test_staff_can_view_but_not_manage_programs(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $staff = $this->createCustomer();
        $this->addMember($business, $staff, BusinessRole::Staff);

        $program = LoyaltyProgram::factory()->forBusiness($business)->create(['name' => 'Stamp Kopi']);

        $this->actingAs($staff)
            ->get(route('business.loyalty.index', $business))
            ->assertOk()
            ->assertSee('Stamp Kopi')
            ->assertDontSee('Program baru');

        $this->actingAs($staff)
            ->get(route('business.loyalty.show', [$business, $program]))
            ->assertOk()
            ->assertDontSee('Tambah aturan');
    }

    public function test_foreign_program_is_not_found_for_other_tenant(): void
    {
        $ownerA = $this->createCustomer();
        $businessA = $this->createBusinessFor($ownerA);
        $ownerB = $this->createCustomer();
        $businessB = $this->createBusinessFor($ownerB);

        $foreign = LoyaltyProgram::factory()->forBusiness($businessB)->create();

        $this->actingAs($ownerA)
            ->get(route('business.loyalty.show', [$businessA, $foreign]))
            ->assertNotFound();
    }

    public function test_owner_can_create_a_program_via_component(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $this->actingAs($owner);

        $component = Volt::test('loyalty.index', [
            'business' => $business,
            'context' => $this->contextFor($business, $owner),
        ])
            ->set('name', 'Stamp Kopi Nusantara')
            ->set('accumulation_mode', 'deduct_cost')
            ->set('stacking_mode', 'highest_only')
            ->call('createProgram')
            ->assertHasNoErrors();

        $program = LoyaltyProgram::query()->firstOrFail();

        $this->assertDatabaseHas('loyalty_programs', [
            'business_id' => $business->getKey(),
            'name' => 'Stamp Kopi Nusantara',
            'status' => ProgramStatus::Draft->value,
        ]);

        $this->assertSame(
            route('business.loyalty.show', [$business, $program]),
            $component->effects['redirect'] ?? null,
        );
    }

    public function test_owner_can_add_a_rule_and_activate_program_via_component(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = LoyaltyProgram::factory()->forBusiness($business)->create();

        $this->actingAs($owner);

        $component = Volt::test('loyalty.show', [
            'business' => $business,
            'program' => $program,
            'context' => $this->contextFor($business, $owner),
        ])
            ->call('newRule')
            ->set('rule_name', 'Satu stamp per transaksi')
            ->set('rule_type', 'per_transaction')
            ->set('rule_stamps_per_transaction', 2)
            ->call('saveRule')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('loyalty_stamp_rules', [
            'loyalty_program_id' => $program->getKey(),
            'name' => 'Satu stamp per transaksi',
            'stamps_per_transaction' => 2,
        ]);

        $component->call('changeStatus', 'active')->assertHasNoErrors();

        $this->assertSame(ProgramStatus::Active, $program->refresh()->status);
    }

    public function test_activation_without_rules_shows_a_validation_message(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = LoyaltyProgram::factory()->forBusiness($business)->create();

        $this->actingAs($owner);

        Volt::test('loyalty.show', [
            'business' => $business,
            'program' => $program,
            'context' => $this->contextFor($business, $owner),
        ])
            ->call('changeStatus', 'active')
            ->assertHasErrors('status');

        $this->assertSame(ProgramStatus::Draft, $program->refresh()->status);
    }

    public function test_preview_uses_server_side_rules_without_persisting(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = LoyaltyProgram::factory()->forBusiness($business)->active()->create();

        app(LoyaltyProgramService::class)->addRule($business, $program, [
            'name' => 'Dua stamp per transaksi',
            'rule_type' => 'per_transaction',
            'stamps_per_transaction' => 2,
        ], $owner);

        $this->actingAs($owner);

        $versionsBefore = LoyaltyProgramVersion::query()->count();

        Volt::test('loyalty.show', [
            'business' => $business,
            'program' => $program,
            'context' => $this->contextFor($business, $owner),
        ])
            ->set('preview_amount', '100000')
            ->assertSee('2 stamp');

        $this->assertSame($versionsBefore, LoyaltyProgramVersion::query()->count());
    }

    public function test_ended_program_page_hides_mutation_controls(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = LoyaltyProgram::factory()->forBusiness($business)->ended()->create(['name' => 'Program Lama']);

        $this->actingAs($owner)
            ->get(route('business.loyalty.show', [$business, $program]))
            ->assertOk()
            ->assertSee('Program Lama')
            ->assertSee('Terkunci')
            ->assertDontSee('Simpan pengaturan');
    }
}
