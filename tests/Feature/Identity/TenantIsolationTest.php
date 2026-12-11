<?php

namespace Tests\Feature\Identity;

use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessStatus;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_active_member_can_access_their_business_dashboard(): void
    {
        $business = $this->createBusiness(['name' => 'Kopi Nusantara']);
        $staff = $this->createCustomer();

        $this->addMember($business, $staff, BusinessRole::Staff);

        $this->actingAs($staff)
            ->get(route('business.dashboard', $business))
            ->assertOk()
            ->assertSee('Kopi Nusantara')
            ->assertSee('Staff');
    }

    public function test_member_of_another_tenant_is_forbidden(): void
    {
        $businessA = $this->createBusiness();
        $businessB = $this->createBusiness();
        $staffA = $this->createCustomer();

        $this->addMember($businessA, $staffA, BusinessRole::Staff);

        $this->actingAs($staffA)
            ->get(route('business.dashboard', $businessB))
            ->assertForbidden();
    }

    public function test_customer_without_membership_cannot_access_business_dashboard(): void
    {
        $business = $this->createBusiness();
        $customer = $this->createCustomer();

        $this->actingAs($customer)
            ->get(route('business.dashboard', $business))
            ->assertForbidden();
    }

    public function test_super_admin_does_not_automatically_get_tenant_access(): void
    {
        $business = $this->createBusiness();
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->get(route('business.dashboard', $business))
            ->assertForbidden();
    }

    public function test_suspended_business_blocks_operations_even_for_owner(): void
    {
        $business = $this->createBusiness();
        $business->forceFill(['status' => BusinessStatus::Suspended->value])->save();

        $owner = $this->createCustomer();
        $this->addMember($business, $owner, BusinessRole::Owner);

        $this->actingAs($owner)
            ->get(route('business.dashboard', $business))
            ->assertForbidden();
    }

    public function test_inactive_membership_is_forbidden(): void
    {
        $business = $this->createBusiness();
        $staff = $this->createCustomer();

        $this->addMember($business, $staff, BusinessRole::Staff, BusinessUserStatus::Inactive);

        $this->actingAs($staff)
            ->get(route('business.dashboard', $business))
            ->assertForbidden();
    }

    public function test_tampered_session_business_context_is_rejected(): void
    {
        $businessA = $this->createBusiness();
        $businessB = $this->createBusiness();
        $staffA = $this->createCustomer();

        $this->addMember($businessA, $staffA);

        $this->actingAs($staffA)
            ->withSession(['current_business_id' => $businessB->getKey()])
            ->get(route('business.entry'))
            ->assertForbidden();
    }

    public function test_session_business_context_is_revalidated_and_reused_when_valid(): void
    {
        $business = $this->createBusiness();
        $staff = $this->createCustomer();

        $this->addMember($business, $staff);

        $this->actingAs($staff)
            ->get(route('business.dashboard', $business))
            ->assertOk();

        $this->actingAs($staff)
            ->get(route('business.entry'))
            ->assertRedirect(route('business.dashboard', $business));
    }

    public function test_team_detail_rejects_a_known_id_from_another_tenant(): void
    {
        $businessA = $this->createBusiness();
        $businessB = $this->createBusiness();
        $ownerA = $this->createCustomer();
        $staffB = $this->createCustomer();

        $this->addMember($businessA, $ownerA, BusinessRole::Owner);
        $staffBMembership = $this->addMember($businessB, $staffB, BusinessRole::Staff);

        $this->actingAs($ownerA)
            ->get(route('business.team.show', [$businessA, $staffBMembership]))
            ->assertNotFound();
    }

    public function test_team_detail_requires_context_of_the_target_business(): void
    {
        $businessA = $this->createBusiness();
        $businessB = $this->createBusiness();
        $ownerA = $this->createCustomer();

        $this->addMember($businessA, $ownerA, BusinessRole::Owner);
        $ownerBMembership = $this->addMember($businessB, $this->createCustomer(), BusinessRole::Owner);

        $this->actingAs($ownerA)
            ->get(route('business.team.show', [$businessB, $ownerBMembership]))
            ->assertForbidden();
    }

    public function test_team_detail_is_available_to_an_active_member_of_the_same_tenant(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();
        $staff = $this->createCustomer(['name' => 'Budi Staff']);

        $this->addMember($business, $owner, BusinessRole::Owner);
        $staffMembership = $this->addMember($business, $staff, BusinessRole::Staff);

        $this->actingAs($owner)
            ->get(route('business.team.show', [$business, $staffMembership]))
            ->assertOk()
            ->assertSee('Budi Staff')
            ->assertSee('Staff');
    }

    public function test_guests_are_redirected_from_business_and_platform_areas(): void
    {
        $business = $this->createBusiness();

        $this->get(route('business.dashboard', $business))->assertRedirect(route('login'));
        $this->get(route('platform.dashboard'))->assertRedirect(route('login'));
    }
}
