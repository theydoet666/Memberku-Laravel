<?php

namespace Tests\Feature\Tenant;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Tenant\BusinessInvitationService;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Models\BusinessUser;
use App\Models\User;
use App\Notifications\BusinessInvitationNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class StaffInvitationTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_owner_invitation_stores_only_a_hashed_token_and_notifies_the_invitee(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $invitee = User::factory()->create();
        $business = $this->createBusinessFor($owner);

        $invitation = app(BusinessInvitationService::class)->invite(
            $business,
            $owner,
            strtoupper($invitee->email),
            BusinessRole::Manager,
        );

        $plainToken = null;

        Notification::assertSentTo(
            $invitee,
            BusinessInvitationNotification::class,
            function (BusinessInvitationNotification $notification) use (&$plainToken): bool {
                $plainToken = $notification->token;

                return true;
            },
        );

        $this->assertNotNull($plainToken);
        $this->assertNotSame($plainToken, $invitation->token_hash);
        $this->assertSame(hash('sha256', $plainToken), $invitation->token_hash);
        $this->assertSame(strtolower($invitee->email), $invitation->email);
        $this->assertSame(BusinessRole::Manager, $invitation->role);
        $this->assertTrue($invitation->isPending());

        $membership = BusinessUser::query()
            ->where('business_id', $business->getKey())
            ->where('user_id', $invitee->getKey())
            ->firstOrFail();

        $this->assertSame('invited', $membership->status->value);
        $this->assertNull($membership->joined_at);

        $this->assertDatabaseHas('activity_logs', [
            'business_id' => $business->getKey(),
            'actor_user_id' => $owner->getKey(),
            'action' => 'business_user.invited',
            'subject_id' => $membership->getKey(),
        ]);
    }

    public function test_manager_and_staff_cannot_invite_people(): void
    {
        $owner = User::factory()->create();
        $invitee = User::factory()->create();
        $business = $this->createBusinessFor($owner);

        foreach ([BusinessRole::Manager, BusinessRole::Staff] as $role) {
            $actor = User::factory()->create();
            $this->addMember($business, $actor, $role);

            try {
                app(BusinessInvitationService::class)->invite($business, $actor, $invitee->email, BusinessRole::Staff);
                $this->fail('Role '.$role->value.' seharusnya tidak dapat mengundang.');
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_owner_role_cannot_be_invited(): void
    {
        $owner = User::factory()->create();
        $invitee = User::factory()->create();
        $business = $this->createBusinessFor($owner);

        $this->expectException(ValidationException::class);

        app(BusinessInvitationService::class)->invite($business, $owner, $invitee->email, BusinessRole::Owner);
    }

    public function test_unregistered_and_blocked_accounts_cannot_be_invited(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner);

        foreach (['tidak-terdaftar@example.com'] as $email) {
            try {
                app(BusinessInvitationService::class)->invite($business, $owner, $email, BusinessRole::Staff);
                $this->fail('Email tidak terdaftar seharusnya ditolak.');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }

        $blocked = User::factory()->create();
        $blocked->forceFill(['status' => UserStatus::Blocked->value])->save();

        $this->expectException(ValidationException::class);

        app(BusinessInvitationService::class)->invite($business, $owner, $blocked->email, BusinessRole::Staff);
    }

    public function test_invitee_accepts_and_becomes_an_active_staff_member(): void
    {
        [$invitation, $token, $invitee, $business] = $this->sendInvitation(BusinessRole::Manager);

        $membership = app(BusinessInvitationService::class)->accept($token, $invitee);

        $this->assertSame('active', $membership->status->value);
        $this->assertSame(BusinessRole::Manager, $membership->role);
        $this->assertNotNull($membership->joined_at);
        $this->assertNotNull($invitation->fresh()->accepted_at);
        $this->assertNull(app(BusinessInvitationService::class)->findByToken($token));

        $this->assertDatabaseHas('activity_logs', [
            'business_id' => $business->getKey(),
            'actor_user_id' => $invitee->getKey(),
            'action' => 'business_user.invitation_accepted',
        ]);

        $this->actingAs($invitee)
            ->get(route('business.dashboard', $business))
            ->assertOk();
    }

    public function test_invitation_token_cannot_be_used_twice(): void
    {
        [$invitation, $token, $invitee] = $this->sendInvitation();

        app(BusinessInvitationService::class)->accept($token, $invitee);

        $this->expectException(ValidationException::class);

        app(BusinessInvitationService::class)->accept($token, $invitee);
    }

    public function test_invitation_is_bound_to_the_invited_email(): void
    {
        [$invitation, $token] = $this->sendInvitation();
        $otherUser = User::factory()->create();

        $this->expectException(AuthorizationException::class);

        app(BusinessInvitationService::class)->accept($token, $otherUser);
    }

    public function test_expired_invitation_cannot_be_accepted(): void
    {
        [$invitation, $token, $invitee] = $this->sendInvitation();

        $invitation->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->expectException(ValidationException::class);

        app(BusinessInvitationService::class)->accept($token, $invitee);
    }

    public function test_invitee_can_decline_and_the_pending_membership_is_removed(): void
    {
        [$invitation, $token, $invitee, $business] = $this->sendInvitation();

        app(BusinessInvitationService::class)->decline($token, $invitee);

        $this->assertNotNull($invitation->fresh()->declined_at);
        $this->assertNull(app(BusinessInvitationService::class)->findByToken($token));

        $this->assertDatabaseMissing('business_users', [
            'business_id' => $business->getKey(),
            'user_id' => $invitee->getKey(),
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'business_id' => $business->getKey(),
            'action' => 'business_user.invitation_declined',
        ]);
    }

    public function test_owner_can_cancel_and_resend_an_invitation(): void
    {
        [$invitation, $oldToken, $invitee, $business] = $this->sendInvitation();

        app(BusinessInvitationService::class)->cancel($business, $invitation, $this->ownerOf($business));

        $this->assertNotNull($invitation->fresh()->cancelled_at);
        $this->assertDatabaseMissing('business_users', [
            'business_id' => $business->getKey(),
            'user_id' => $invitee->getKey(),
        ]);

        $this->expectException(ValidationException::class);

        app(BusinessInvitationService::class)->accept($oldToken, $invitee);
    }

    public function test_resend_rotates_the_token_and_invalidates_the_old_link(): void
    {
        [$invitation, $oldToken, $invitee, $business] = $this->sendInvitation();

        $owner = $this->ownerOf($business);

        Notification::fake();

        $result = app(BusinessInvitationService::class)->resend($business, $invitation, $owner);
        $newToken = $result['token'];

        $this->assertNotSame($oldToken, $newToken);
        $this->assertNull(app(BusinessInvitationService::class)->findByToken($oldToken));
        $this->assertNotNull(app(BusinessInvitationService::class)->findByToken($newToken));

        $membership = app(BusinessInvitationService::class)->accept($newToken, $invitee);

        $this->assertSame('active', $membership->status->value);

        $this->assertDatabaseHas('activity_logs', [
            'business_id' => $business->getKey(),
            'action' => 'business_user.invitation_resent',
        ]);
    }

    public function test_suspended_business_rejects_invitations_and_acceptance(): void
    {
        [$invitation, $token, $invitee, $business] = $this->sendInvitation();

        $business->forceFill(['status' => BusinessStatus::Suspended->value])->save();

        $this->expectException(ValidationException::class);

        app(BusinessInvitationService::class)->accept($token, $invitee);
    }

    public function test_invitation_page_requires_login_and_the_matching_account(): void
    {
        [, $token, $invitee, $business] = $this->sendInvitation();

        $this->get(route('invitations.show', ['token' => $token]))
            ->assertRedirect(route('login'));

        $otherUser = User::factory()->create();

        $this->actingAs($otherUser)
            ->get(route('invitations.show', ['token' => $token]))
            ->assertForbidden();

        $this->actingAs($invitee)
            ->get(route('invitations.show', ['token' => $token]))
            ->assertOk()
            ->assertSee($business->name)
            ->assertSee('Terima undangan');
    }

    public function test_invitation_page_shows_expired_state(): void
    {
        [$invitation, $token, $invitee] = $this->sendInvitation();

        $invitation->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->actingAs($invitee)
            ->get(route('invitations.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('kedaluwarsa');
    }

    /**
     * @return array{0: BusinessInvitation, 1: string, 2: User, 3: Business}
     */
    private function sendInvitation(BusinessRole $role = BusinessRole::Staff): array
    {
        Notification::fake();

        $owner = User::factory()->create();
        $invitee = User::factory()->create();
        $business = $this->createBusinessFor($owner);

        $invitation = app(BusinessInvitationService::class)->invite($business, $owner, $invitee->email, $role);

        $token = null;

        Notification::assertSentTo(
            $invitee,
            BusinessInvitationNotification::class,
            function (BusinessInvitationNotification $notification) use (&$token): bool {
                $token = $notification->token;

                return true;
            },
        );

        return [$invitation, $token, $invitee, $business];
    }

    private function ownerOf(Business $business): User
    {
        return $business->businessUsers()
            ->where('role', BusinessRole::Owner->value)
            ->firstOrFail()
            ->user;
    }
}
