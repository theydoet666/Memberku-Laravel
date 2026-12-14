<?php

namespace Tests\Feature\Notifications;

use App\Domain\Notifications\Enums\NotificationType;
use App\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class NotificationHttpTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_guests_are_redirected_from_notifications(): void
    {
        $this->get(route('notifications.index'))
            ->assertRedirect(route('login'));

        $this->get(route('settings.notifications'))
            ->assertRedirect(route('login'));
    }

    public function test_customer_only_sees_their_own_notifications(): void
    {
        $user = $this->createCustomer();
        $other = $this->createCustomer();

        Notification::factory()->create([
            'user_id' => $user->getKey(),
            'type' => NotificationType::TransactionCompleted->value,
            'title' => 'Notifikasi milik saya',
        ]);
        Notification::factory()->create([
            'user_id' => $other->getKey(),
            'type' => NotificationType::TransactionCompleted->value,
            'title' => 'Notifikasi milik orang lain',
        ]);

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Notifikasi milik saya')
            ->assertDontSee('Notifikasi milik orang lain');
    }

    public function test_user_can_mark_a_notification_read(): void
    {
        $user = $this->createCustomer();
        $notification = Notification::factory()->create(['user_id' => $user->getKey()]);

        $this->actingAs($user);

        Volt::test('notifications.index')
            ->call('markRead', $notification->getKey())
            ->assertHasNoErrors();

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_user_cannot_mark_another_users_notification_read(): void
    {
        $user = $this->createCustomer();
        $other = $this->createCustomer();
        $notification = Notification::factory()->create(['user_id' => $other->getKey()]);

        $this->actingAs($user);

        Volt::test('notifications.index')
            ->call('markRead', $notification->getKey())
            ->assertHasNoErrors();

        // The foreign notification stays unread.
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_user_can_mark_all_read(): void
    {
        $user = $this->createCustomer();
        Notification::factory()->count(3)->create(['user_id' => $user->getKey()]);

        $this->actingAs($user);

        Volt::test('notifications.index')
            ->call('markAllRead')
            ->assertHasNoErrors();

        $this->assertSame(0, Notification::query()->where('user_id', $user->getKey())->whereNull('read_at')->count());
    }

    public function test_notification_settings_page_renders(): void
    {
        $user = $this->createCustomer();

        $this->actingAs($user)
            ->get(route('settings.notifications'))
            ->assertOk()
            ->assertSee('Notifikasi');
    }

    public function test_user_can_save_notification_preferences(): void
    {
        $user = $this->createCustomer();

        $this->actingAs($user);

        Volt::test('settings.notifications')
            ->set('prefs.transaction_completed.email', false)
            ->call('save')
            ->assertHasNoErrors();

        $user->refresh();

        $this->assertTrue($user->notificationPreferences()->wantsInApp(NotificationType::TransactionCompleted));
        $this->assertFalse($user->notificationPreferences()->wantsEmail(NotificationType::TransactionCompleted));
    }
}
