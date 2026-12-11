<?php

namespace Tests\Feature\Tenant;

use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\BusinessInvitationService;
use App\Domain\Tenant\BusinessUserService;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Models\BusinessUser;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class TeamManagementTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_all_tenant_roles_can_view_the_team_page_but_only_their_own_staff(): void
    {
        $owner = User::factory()->create(['name' => 'Owner Utama']);
        $manager = User::factory()->create(['name' => 'Manager Satu']);
        $staff = User::factory()->create(['name' => 'Staff Satu']);
        $outsider = User::factory()->create(['name' => 'Orang Tenant Lain']);

        $business = $this->createBusinessFor($owner);
        $this->addMember($business, $manager, BusinessRole::Manager);
        $this->addMember($business, $staff, BusinessRole::Staff);

        $otherBusiness = $this->createBusinessFor($outsider);

        foreach ([$owner, $manager, $staff] as $viewer) {
            $this->actingAs($viewer)
                ->get(route('business.team', $business))
                ->assertOk()
                ->assertSee('Manager Satu')
                ->assertSee('Staff Satu')
                ->assertDontSee('Orang Tenant Lain');
        }

        $this->assertNotSame($business->getKey(), $otherBusiness->getKey());
    }

    public function test_customers_and_other_tenants_cannot_view_the_team_page(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner);

        $this->actingAs(User::factory()->create())
            ->get(route('business.team', $business))
            ->assertForbidden();

        $otherOwner = User::factory()->create();
        $this->createBusinessFor($otherOwner);

        $this->actingAs($otherOwner)
            ->get(route('business.team', $business))
            ->assertForbidden();
    }

    public function test_owner_can_change_a_staff_role_and_the_change_is_audited(): void
    {
        $owner = User::factory()->create();
        $staff = User::factory()->create();
        $business = $this->createBusinessFor($owner);
        $membership = $this->addMember($business, $staff, BusinessRole::Staff);

        app(BusinessUserService::class)->changeRole($business, $membership, BusinessRole::Manager, $owner);

        $this->assertSame(BusinessRole::Manager, $membership->fresh()->role);

        $this->assertDatabaseHas('activity_logs', [
            'business_id' => $business->getKey(),
            'actor_user_id' => $owner->getKey(),
            'action' => 'business_user.role_changed',
        ]);
    }

    public function test_staff_cannot_change_roles_and_owner_membership_is_protected(): void
    {
        $owner = User::factory()->create();
        $staff = User::factory()->create();
        $manager = User::factory()->create();
        $business = $this->createBusinessFor($owner);
        $staffMembership = $this->addMember($business, $staff, BusinessRole::Staff);
        $this->addMember($business, $manager, BusinessRole::Manager);
        $ownerMembership = $business->businessUsers()->where('role', BusinessRole::Owner->value)->firstOrFail();

        try {
            app(BusinessUserService::class)->changeRole($business, $staffMembership, BusinessRole::Manager, $staff);
            $this->fail('Staff tidak boleh mengubah role.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $this->expectException(AuthorizationException::class);

        app(BusinessUserService::class)->changeRole($business, $ownerMembership, BusinessRole::Manager, $owner);
    }

    public function test_role_change_rejects_a_membership_from_another_business(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner);

        $otherBusiness = $this->createBusiness();
        $foreignMembership = $this->addMember($otherBusiness, User::factory()->create());

        $this->expectException(AuthorizationException::class);

        app(BusinessUserService::class)->changeRole($business, $foreignMembership, BusinessRole::Manager, $owner);
    }

    public function test_deactivation_blocks_tenant_access_and_reactivation_restores_it(): void
    {
        $owner = User::factory()->create();
        $staff = User::factory()->create();
        $business = $this->createBusinessFor($owner);
        $membership = $this->addMember($business, $staff, BusinessRole::Staff);

        app(BusinessUserService::class)->deactivate($business, $membership, $owner);

        $this->assertSame(BusinessUserStatus::Inactive, $membership->fresh()->status);

        $this->assertDatabaseHas('activity_logs', [
            'business_id' => $business->getKey(),
            'actor_user_id' => $owner->getKey(),
            'action' => 'business_user.deactivated',
        ]);

        $this->actingAs($staff)
            ->get(route('business.dashboard', $business))
            ->assertForbidden();

        app(BusinessUserService::class)->reactivate($business, $membership->fresh(), $owner);

        $this->assertSame(BusinessUserStatus::Active, $membership->fresh()->status);

        $this->assertDatabaseHas('activity_logs', [
            'business_id' => $business->getKey(),
            'actor_user_id' => $owner->getKey(),
            'action' => 'business_user.reactivated',
        ]);

        $this->actingAs($staff)
            ->get(route('business.dashboard', $business))
            ->assertOk();
    }

    public function test_owner_membership_cannot_be_deactivated(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner);
        $ownerMembership = $business->businessUsers()->where('role', BusinessRole::Owner->value)->firstOrFail();

        $this->expectException(AuthorizationException::class);

        app(BusinessUserService::class)->deactivate($business, $ownerMembership, $owner);
    }

    public function test_deactivating_staff_invalidates_pending_invitations(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $invitee = User::factory()->create();
        $business = $this->createBusinessFor($owner);

        $invitation = app(BusinessInvitationService::class)->invite(
            $business,
            $owner,
            $invitee->email,
            BusinessRole::Staff,
        );

        $membership = BusinessUser::query()
            ->where('business_id', $business->getKey())
            ->where('user_id', $invitee->getKey())
            ->firstOrFail();

        app(BusinessUserService::class)->deactivate($business, $membership, $owner);

        $this->assertNotNull($invitation->fresh()->cancelled_at);
    }

    public function test_team_component_handles_invite_role_change_and_deactivation(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $staff = User::factory()->create();
        $business = $this->createBusinessFor($owner);
        $membership = $this->addMember($business, $staff, BusinessRole::Staff);

        $ownerMembership = $business->businessUsers()->where('role', BusinessRole::Owner->value)->firstOrFail();
        $context = new BusinessContext($business, $ownerMembership);

        $this->actingAs($owner);

        $component = Volt::test('business.team', ['business' => $business, 'context' => $context])
            ->set('inviteEmail', $staff->email)
            ->call('invite')
            ->assertHasErrors('inviteEmail');

        $newInvitee = User::factory()->create();

        $component
            ->set('inviteEmail', $newInvitee->email)
            ->set('inviteRole', 'manager')
            ->call('invite')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('business_invitations', [
            'business_id' => $business->getKey(),
            'email' => $newInvitee->email,
            'role' => BusinessRole::Manager->value,
        ]);

        $component->call('changeRole', $membership->getKey(), 'manager')->assertHasNoErrors();
        $this->assertSame(BusinessRole::Manager, $membership->fresh()->role);

        $component->call('deactivate', $membership->getKey())->assertHasNoErrors();
        $this->assertSame(BusinessUserStatus::Inactive, $membership->fresh()->status);

        $component->call('reactivate', $membership->getKey())->assertHasNoErrors();
        $this->assertSame(BusinessUserStatus::Active, $membership->fresh()->status);
    }
}
