<?php

namespace Tests\Feature\Membership;

use App\Domain\Membership\Enums\MembershipStatus;
use App\Domain\Membership\MembershipService;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessStatus;
use App\Models\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class MembershipHttpTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_guests_are_redirected_from_membership_areas(): void
    {
        $business = $this->createBusiness();

        $this->get(route('membership.join', $business))->assertRedirect(route('login'));
        $this->get(route('business.members', $business))->assertRedirect(route('login'));
    }

    public function test_customer_without_staff_role_cannot_open_members_page(): void
    {
        $business = $this->createBusiness();
        $customer = $this->createCustomer();

        $this->actingAs($customer)
            ->get(route('business.members', $business))
            ->assertForbidden();
    }

    public function test_staff_can_open_members_page_and_see_only_their_business_members(): void
    {
        $businessA = $this->createBusiness(['name' => 'Kopi Nusantara']);
        $businessB = $this->createBusiness(['name' => 'Barber Studio']);
        $staff = $this->createCustomer();
        $this->addMember($businessA, $staff, BusinessRole::Staff);

        app(MembershipService::class)->join($businessA, $this->createCustomer(['name' => 'Budi Member A']));
        app(MembershipService::class)->join($businessB, $this->createCustomer(['name' => 'Budi Member B']));

        $this->actingAs($staff)
            ->get(route('business.members', $businessA))
            ->assertOk()
            ->assertSee('Budi Member A')
            ->assertDontSee('Budi Member B');
    }

    public function test_member_of_another_tenant_is_forbidden_on_members_page(): void
    {
        $businessA = $this->createBusiness();
        $businessB = $this->createBusiness();
        $staffA = $this->createCustomer();
        $this->addMember($businessA, $staffA, BusinessRole::Staff);

        $this->actingAs($staffA)
            ->get(route('business.members', $businessB))
            ->assertForbidden();
    }

    public function test_member_detail_rejects_a_known_membership_from_another_tenant(): void
    {
        $businessA = $this->createBusiness();
        $businessB = $this->createBusiness();
        $staffA = $this->createCustomer();
        $this->addMember($businessA, $staffA, BusinessRole::Staff);

        $foreign = app(MembershipService::class)->join($businessB, $this->createCustomer());

        $this->actingAs($staffA)
            ->get(route('business.members.show', [$businessA, $foreign]))
            ->assertNotFound();
    }

    public function test_staff_can_register_existing_customer_via_component(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();
        $this->addMember($business, $owner, BusinessRole::Owner);

        $ownerContext = new BusinessContext($business, $business->businessUsers()->where('role', BusinessRole::Owner->value)->firstOrFail());
        $customer = $this->createCustomer();

        $this->actingAs($owner);

        Volt::test('membership.index', ['business' => $business, 'context' => $ownerContext])
            ->set('identifier', $customer->email)
            ->call('joinByStaff')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('memberships', [
            'business_id' => $business->getKey(),
            'customer_id' => $customer->getKey(),
        ]);
    }

    public function test_scan_lookup_is_tenant_bound_via_component(): void
    {
        $businessA = $this->createBusiness();
        $businessB = $this->createBusiness();
        $staffA = $this->createCustomer();
        $this->addMember($businessA, $staffA, BusinessRole::Staff);

        $staffContext = new BusinessContext($businessA, $businessA->businessUsers()->where('user_id', $staffA->getKey())->firstOrFail());

        $foreign = app(MembershipService::class)->join($businessB, $this->createCustomer());
        $foreignCode = app(MembershipService::class)->issueCard($foreign)->public_code;

        $this->actingAs($staffA);

        Volt::test('membership.scan', ['business' => $businessA, 'context' => $staffContext])
            ->set('code', $foreignCode)
            ->call('scan')
            ->assertHasNoErrors()
            ->assertSet('result', null);
    }

    public function test_customer_card_is_private_to_the_membership_owner(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();
        $intruder = $this->createCustomer();

        $membership = app(MembershipService::class)->join($business, $owner);

        $this->actingAs($owner)
            ->get(route('membership.card', $membership))
            ->assertOk()
            ->assertSee($membership->member_number);

        $this->actingAs($intruder)
            ->get(route('membership.card', $membership))
            ->assertNotFound();
    }

    public function test_join_page_shows_existing_membership_instead_of_duplicate(): void
    {
        $business = $this->createBusiness(['name' => 'Kopi Nusantara']);
        $customer = $this->createCustomer();

        $membership = app(MembershipService::class)->join($business, $customer);

        $this->actingAs($customer)
            ->get(route('membership.join', $business))
            ->assertOk()
            ->assertSee('Anda sudah menjadi member')
            ->assertSee($membership->member_number);

        $this->assertSame(1, Membership::query()->where('business_id', $business->getKey())->count());
    }

    public function test_join_page_shows_not_active_for_pending_business(): void
    {
        $business = $this->createBusiness();
        $business->forceFill(['status' => BusinessStatus::Pending->value])->save();
        $customer = $this->createCustomer();

        $this->actingAs($customer)
            ->get(route('membership.join', $business))
            ->assertOk()
            ->assertSee('belum aktif');
    }

    public function test_customer_can_join_via_component(): void
    {
        $business = $this->createBusiness();
        $customer = $this->createCustomer();

        $this->actingAs($customer);

        Volt::test('membership.join', ['business' => $business])
            ->call('join')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('memberships', [
            'business_id' => $business->getKey(),
            'customer_id' => $customer->getKey(),
            'status' => MembershipStatus::Active->value,
        ]);
    }

    public function test_dashboard_lists_customer_memberships(): void
    {
        $business = $this->createBusiness(['name' => 'Laundry Bersih']);
        $customer = $this->createCustomer();

        $membership = app(MembershipService::class)->join($business, $customer);

        $this->actingAs($customer)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Laundry Bersih')
            ->assertSee($membership->member_number);
    }

    public function test_staff_is_not_force_redirected_from_dashboard(): void
    {
        $business = $this->createBusiness(['name' => 'Kopi Nusantara']);
        $staff = $this->createCustomer();
        $this->addMember($business, $staff, BusinessRole::Staff);

        $this->actingAs($staff)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Kopi Nusantara');
    }
}
