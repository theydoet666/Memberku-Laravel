<?php

namespace Tests\Feature\Identity;

use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Domain\Tenant\Enums\Permission;
use App\Models\BusinessUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class AuthorizationMatrixTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_owner_receives_every_tenant_permission(): void
    {
        $this->assertSame(Permission::cases(), BusinessRole::Owner->permissions());
    }

    public function test_manager_cannot_manage_staff_or_business_settings(): void
    {
        $this->assertTrue(BusinessRole::Manager->hasPermission(Permission::TransactionVoid));
        $this->assertTrue(BusinessRole::Manager->hasPermission(Permission::AuditView));
        $this->assertFalse(BusinessRole::Manager->hasPermission(Permission::StaffManage));
        $this->assertFalse(BusinessRole::Manager->hasPermission(Permission::BusinessUpdate));
        $this->assertFalse(BusinessRole::Manager->hasPermission(Permission::SettingManage));
    }

    public function test_staff_cannot_void_transactions_manage_rewards_or_view_audit(): void
    {
        $this->assertTrue(BusinessRole::Staff->hasPermission(Permission::TransactionCreate));
        $this->assertTrue(BusinessRole::Staff->hasPermission(Permission::RewardRedeem));
        $this->assertFalse(BusinessRole::Staff->hasPermission(Permission::TransactionVoid));
        $this->assertFalse(BusinessRole::Staff->hasPermission(Permission::RewardManage));
        $this->assertFalse(BusinessRole::Staff->hasPermission(Permission::AuditView));
        $this->assertFalse(BusinessRole::Staff->hasPermission(Permission::StaffManage));
    }

    public function test_business_policy_enforces_owner_only_actions(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();
        $manager = $this->createCustomer();
        $staff = $this->createCustomer();

        $this->addMember($business, $owner, BusinessRole::Owner);
        $this->addMember($business, $manager, BusinessRole::Manager);
        $this->addMember($business, $staff, BusinessRole::Staff);

        $this->assertTrue(Gate::forUser($owner)->allows('manageStaff', $business));
        $this->assertFalse(Gate::forUser($manager)->allows('manageStaff', $business));
        $this->assertFalse(Gate::forUser($staff)->allows('manageStaff', $business));

        $this->assertTrue(Gate::forUser($owner)->allows('update', $business));
        $this->assertFalse(Gate::forUser($manager)->allows('update', $business));

        $this->assertTrue(Gate::forUser($manager)->allows('viewAudit', $business));
        $this->assertFalse(Gate::forUser($staff)->allows('viewAudit', $business));
    }

    public function test_customer_without_membership_has_no_business_access(): void
    {
        $business = $this->createBusiness();
        $customer = $this->createCustomer();

        $this->assertFalse(Gate::forUser($customer)->allows('view', $business));
        $this->assertFalse($customer->hasBusinessPermission($business, Permission::CustomerView));
    }

    public function test_inactive_membership_loses_all_permissions(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();

        $this->addMember($business, $owner, BusinessRole::Owner, BusinessUserStatus::Inactive);

        $this->assertFalse(Gate::forUser($owner)->allows('view', $business));
        $this->assertFalse($owner->hasBusinessPermission($business, Permission::BusinessView));
    }

    public function test_owner_can_update_staff_but_staff_cannot_update_anyone(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();
        $staff = $this->createCustomer();

        $this->addMember($business, $owner, BusinessRole::Owner);
        $staffMembership = $this->addMember($business, $staff, BusinessRole::Staff);

        $this->assertTrue(Gate::forUser($owner)->allows('update', $staffMembership));
        $this->assertFalse(Gate::forUser($staff)->allows('update', $staffMembership));
    }

    public function test_owner_membership_cannot_be_modified_through_team_policy(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();

        $ownerMembership = $this->addMember($business, $owner, BusinessRole::Owner);

        $this->assertInstanceOf(BusinessUser::class, $ownerMembership);
        $this->assertFalse(Gate::forUser($owner)->allows('update', $ownerMembership));
    }
}
