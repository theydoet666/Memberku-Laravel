<?php

namespace Tests\Feature\Membership;

use App\Domain\Membership\Enums\MembershipSource;
use App\Domain\Membership\Enums\MembershipStatus;
use App\Domain\Membership\MembershipService;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessStatus;
use App\Models\Membership;
use App\Models\MembershipStatusHistory;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class MembershipServiceTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private function service(): MembershipService
    {
        return app(MembershipService::class);
    }

    public function test_join_creates_active_membership_with_unique_member_number_and_card(): void
    {
        $business = $this->createBusiness();
        $customer = $this->createCustomer();

        $membership = $this->service()->join($business, $customer);

        $this->assertInstanceOf(Membership::class, $membership);
        $this->assertSame(MembershipStatus::Active, $membership->status);
        $this->assertSame('MBR-00001', $membership->member_number);
        $this->assertSame(MembershipSource::SelfSignup, $membership->source);
        $this->assertNotNull($membership->card);
        $this->assertNotNull($membership->card->public_code);
    }

    public function test_join_is_idempotent_and_does_not_create_duplicate_or_new_number(): void
    {
        $business = $this->createBusiness();
        $customer = $this->createCustomer();

        $first = $this->service()->join($business, $customer);
        $second = $this->service()->join($business, $customer);

        $this->assertSame($first->getKey(), $second->getKey());
        $this->assertSame('MBR-00001', $first->member_number);
        $this->assertSame(1, Membership::query()->where('business_id', $business->getKey())->count());

        // No member number consumed by the duplicate request.
        $other = $this->createCustomer();
        $third = $this->service()->join($business, $other);
        $this->assertSame('MBR-00002', $third->member_number);
    }

    public function test_customer_can_join_multiple_businesses(): void
    {
        $businessA = $this->createBusiness();
        $businessB = $this->createBusiness();
        $customer = $this->createCustomer();

        $this->service()->join($businessA, $customer);
        $this->service()->join($businessB, $customer);

        $this->assertSame(2, $customer->memberships()->count());
        $this->assertSame(1, $customer->memberships()->where('business_id', $businessA->getKey())->count());
        $this->assertSame(1, $customer->memberships()->where('business_id', $businessB->getKey())->count());
    }

    public function test_member_numbers_are_unique_per_business_but_independent_across_businesses(): void
    {
        $businessA = $this->createBusiness();
        $businessB = $this->createBusiness();

        $this->service()->join($businessA, $this->createCustomer());
        $this->service()->join($businessB, $this->createCustomer());

        $this->assertSame('MBR-00001', Membership::where('business_id', $businessA->getKey())->value('member_number'));
        $this->assertSame('MBR-00001', Membership::where('business_id', $businessB->getKey())->value('member_number'));
    }

    public function test_join_respects_custom_member_number_format(): void
    {
        $business = $this->createBusiness([
            'member_number_prefix' => 'KP',
            'member_number_padding' => 4,
            'member_number_format' => '{prefix}{number}',
        ]);

        $membership = $this->service()->join($business, $this->createCustomer());

        $this->assertSame('KP0001', $membership->member_number);
    }

    public function test_suspended_business_cannot_accept_members(): void
    {
        $business = $this->createBusiness();
        $business->forceFill(['status' => BusinessStatus::Suspended->value])->save();

        $this->expectException(ValidationException::class);

        $this->service()->join($business, $this->createCustomer());
    }

    public function test_blocked_customer_cannot_join(): void
    {
        $business = $this->createBusiness();
        $customer = User::factory()->blocked()->create();

        $this->expectException(ValidationException::class);

        $this->service()->join($business, $customer);
    }

    public function test_join_by_staff_registers_existing_account_by_email_or_phone(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();
        $this->addMember($business, $owner, BusinessRole::Owner);

        $customer = $this->createCustomer(['phone' => '08123456789']);

        $membership = $this->service()->joinByStaff($business, $owner, $customer->email);

        $this->assertSame(MembershipSource::Staff, $membership->source);
        $this->assertSame((int) $customer->getKey(), (int) $membership->customer_id);
        $this->assertSame((int) $owner->getKey(), (int) $membership->created_by);

        $byPhone = $this->service()->joinByStaff($business, $owner, '08123456789');
        $this->assertSame($membership->getKey(), $byPhone->getKey());
    }

    public function test_join_by_staff_rejects_unregistered_identifier(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();
        $this->addMember($business, $owner, BusinessRole::Owner);

        $this->expectException(ValidationException::class);

        $this->service()->joinByStaff($business, $owner, 'ghost@example.com');
    }

    public function test_join_by_staff_requires_an_active_business_role(): void
    {
        $business = $this->createBusiness();
        $customer = $this->createCustomer(); // no business_users row

        $this->expectException(AuthorizationException::class);

        $this->service()->joinByStaff($business, $customer, $this->createCustomer()->email);
    }

    public function test_status_transition_records_history_and_rejects_invalid_transitions(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();
        $this->addMember($business, $owner, BusinessRole::Owner);

        $customer = $this->createCustomer();
        $membership = $this->service()->join($business, $customer);

        $this->service()->changeStatus($business, $membership, MembershipStatus::Suspended, $owner, 'curang');
        $membership->refresh();

        $this->assertSame(MembershipStatus::Suspended, $membership->status);
        $this->assertSame('curang', $membership->notes);
        $this->assertSame(2, $membership->statusHistories()->count());

        // cancelled is terminal and cannot move back to active.
        $this->service()->changeStatus($business, $membership, MembershipStatus::Cancelled, $owner, 'berhenti');
        $this->expectException(ValidationException::class);
        $this->service()->changeStatus($business, $membership->refresh(), MembershipStatus::Active, $owner, 'rejoin');
    }

    public function test_status_change_requires_reason_for_suspension(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();
        $this->addMember($business, $owner, BusinessRole::Owner);

        $membership = $this->service()->join($business, $this->createCustomer());

        $this->expectException(ValidationException::class);

        $this->service()->changeStatus($business, $membership, MembershipStatus::Suspended, $owner);
    }

    public function test_status_change_rejects_membership_from_another_business(): void
    {
        $businessA = $this->createBusiness();
        $businessB = $this->createBusiness();
        $ownerA = $this->createCustomer();
        $this->addMember($businessA, $ownerA, BusinessRole::Owner);

        $foreign = $this->service()->join($businessB, $this->createCustomer());

        $this->expectException(ValidationException::class);

        $this->service()->changeStatus($businessA, $foreign, MembershipStatus::Suspended, $ownerA, 'x');
    }

    public function test_identity_code_lookup_is_scoped_to_business(): void
    {
        $businessA = $this->createBusiness();
        $businessB = $this->createBusiness();

        $membership = $this->service()->join($businessA, $this->createCustomer());
        $code = $this->service()->issueCard($membership)->public_code;

        $this->assertSame($membership->getKey(), $this->service()->findByIdentityCode($businessA, $code)?->getKey());
        $this->assertNull($this->service()->findByIdentityCode($businessB, $code));
        $this->assertNull($this->service()->findByIdentityCode($businessA, 'bogus-code'));
    }

    public function test_card_code_is_stable_across_renders(): void
    {
        $business = $this->createBusiness();
        $membership = $this->service()->join($business, $this->createCustomer());

        $first = $this->service()->issueCard($membership);
        $second = $this->service()->issueCard($membership->refresh());

        $this->assertSame($first->getKey(), $second->getKey());
        $this->assertSame($first->public_code, $second->public_code);
    }

    public function test_expire_due_marks_past_expiry_and_writes_history(): void
    {
        $business = $this->createBusiness();
        $owner = $this->createCustomer();
        $this->addMember($business, $owner, BusinessRole::Owner);

        $membership = $this->service()->join($business, $this->createCustomer());
        $membership->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->assertSame(1, $this->service()->expireDue());

        $membership->refresh();
        $this->assertSame(MembershipStatus::Expired, $membership->status);
        $this->assertNotNull(
            MembershipStatusHistory::where('membership_id', $membership->getKey())
                ->where('to_status', MembershipStatus::Expired->value)
                ->first(),
        );
    }
}
