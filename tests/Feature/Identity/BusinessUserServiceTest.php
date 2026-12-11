<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Tenant\BusinessUserService;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessStatus;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Models\ActivityLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class BusinessUserServiceTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_owner_can_invite_an_existing_account_and_it_is_audited(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();
        $invitee = $this->createCustomer();

        $this->addMember($business, $owner, BusinessRole::Owner);

        $membership = app(BusinessUserService::class)->invite(
            $business,
            $owner,
            $invitee->email,
            BusinessRole::Staff,
        );

        $this->assertSame(BusinessUserStatus::Invited, $membership->status);
        $this->assertSame(BusinessRole::Staff, $membership->role);
        $this->assertSame($owner->getKey(), $membership->invited_by);

        $this->assertDatabaseHas('activity_logs', [
            'business_id' => $business->getKey(),
            'actor_user_id' => $owner->getKey(),
            'action' => 'business_user.invited',
            'subject_id' => $membership->getKey(),
        ]);
    }

    public function test_staff_cannot_invite_another_user(): void
    {
        $business = $this->createBusiness();
        $staff = $this->createCustomer();
        $invitee = $this->createCustomer();

        $this->addMember($business, $staff, BusinessRole::Staff);

        $this->expectException(AuthorizationException::class);

        app(BusinessUserService::class)->invite(
            $business,
            $staff,
            $invitee->email,
            BusinessRole::Staff,
        );
    }

    public function test_owner_role_cannot_be_invited(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();
        $invitee = $this->createCustomer();

        $this->addMember($business, $owner, BusinessRole::Owner);

        $this->expectException(ValidationException::class);

        app(BusinessUserService::class)->invite(
            $business,
            $owner,
            $invitee->email,
            BusinessRole::Owner,
        );
    }

    public function test_owner_can_change_staff_role_and_the_change_is_audited(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();
        $staff = $this->createCustomer();

        $this->addMember($business, $owner, BusinessRole::Owner);
        $membership = $this->addMember($business, $staff, BusinessRole::Staff);

        app(BusinessUserService::class)->changeRole(
            $business,
            $membership,
            BusinessRole::Manager,
            $owner,
        );

        $this->assertSame(BusinessRole::Manager, $membership->fresh()->role);

        $log = ActivityLog::query()
            ->where('action', 'business_user.role_changed')
            ->firstOrFail();

        $this->assertSame('staff', $log->metadata['from']);
        $this->assertSame('manager', $log->metadata['to']);
        $this->assertSame($business->getKey(), $log->business_id);
    }

    public function test_owner_membership_role_change_is_rejected(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();

        $ownerMembership = $this->addMember($business, $owner, BusinessRole::Owner);

        $this->expectException(AuthorizationException::class);

        app(BusinessUserService::class)->changeRole(
            $business,
            $ownerMembership,
            BusinessRole::Manager,
            $owner,
        );
    }

    public function test_suspended_business_rejects_staff_changes(): void
    {
        $business = $this->createBusiness([
            'status' => BusinessStatus::Suspended->value,
        ]);
        $owner = $this->createCustomer();
        $invitee = $this->createCustomer();

        $this->addMember($business, $owner, BusinessRole::Owner);

        $this->expectException(ValidationException::class);

        app(BusinessUserService::class)->invite(
            $business,
            $owner,
            $invitee->email,
            BusinessRole::Staff,
        );
    }

    public function test_blocked_account_cannot_be_invited(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();
        $blockedUser = $this->createCustomer();
        $blockedUser->forceFill(['status' => UserStatus::Blocked->value])->save();

        $this->addMember($business, $owner, BusinessRole::Owner);

        $this->expectException(ValidationException::class);

        app(BusinessUserService::class)->invite(
            $business,
            $owner,
            $blockedUser->email,
            BusinessRole::Staff,
        );
    }

    public function test_owner_can_deactivate_staff_and_it_is_audited(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();
        $staff = $this->createCustomer();

        $this->addMember($business, $owner, BusinessRole::Owner);
        $membership = $this->addMember($business, $staff, BusinessRole::Staff);

        app(BusinessUserService::class)->deactivate($business, $membership, $owner);

        $this->assertSame(BusinessUserStatus::Inactive, $membership->fresh()->status);

        $this->assertDatabaseHas('activity_logs', [
            'business_id' => $business->getKey(),
            'actor_user_id' => $owner->getKey(),
            'action' => 'business_user.deactivated',
            'subject_id' => $membership->getKey(),
        ]);
    }
}
