<?php

namespace Tests\Feature\Notifications;

use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Notifications\NotificationService;
use App\Models\Notification;
use App\Notifications\CustomerNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class NotificationServiceTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private function service(): NotificationService
    {
        return app(NotificationService::class);
    }

    public function test_dispatch_creates_in_app_notification(): void
    {
        NotificationFacade::fake();

        $user = $this->createCustomer();
        $business = $this->createBusiness();

        $this->service()->dispatch(
            $user,
            NotificationType::TransactionCompleted,
            'Stamp baru diterima',
            'Anda menerima 5 stamp.',
            $business,
            ['stamps' => 5],
        );

        $notification = Notification::query()->where('user_id', $user->getKey())->firstOrFail();

        $this->assertSame(NotificationType::TransactionCompleted, $notification->type);
        $this->assertSame('Stamp baru diterima', $notification->title);
        $this->assertSame($business->getKey(), $notification->business_id);
        $this->assertSame(['stamps' => 5], $notification->data);
        $this->assertTrue($notification->isUnread());
    }

    public function test_dispatch_sends_email_by_default(): void
    {
        NotificationFacade::fake();

        $user = $this->createCustomer();

        $this->service()->dispatch($user, NotificationType::TransactionCompleted, 'T', 'B');

        NotificationFacade::assertSentTo($user, CustomerNotification::class);
    }

    public function test_email_is_skipped_when_category_disabled(): void
    {
        NotificationFacade::fake();

        $user = $this->createCustomer();
        $user->forceFill(['notification_preferences' => [
            'in_app' => ['transaction_completed'],
            'email' => [],
        ]])->save();

        $this->service()->dispatch($user, NotificationType::TransactionCompleted, 'T', 'B');

        NotificationFacade::assertNotSentTo($user, CustomerNotification::class);
        $this->assertSame(1, Notification::query()->where('user_id', $user->getKey())->count());
    }

    public function test_in_app_is_skipped_when_category_disabled(): void
    {
        NotificationFacade::fake();

        $user = $this->createCustomer();
        $user->forceFill(['notification_preferences' => [
            'in_app' => [],
            'email' => [],
        ]])->save();

        $this->service()->dispatch($user, NotificationType::TransactionCompleted, 'T', 'B');

        $this->assertSame(0, Notification::query()->where('user_id', $user->getKey())->count());
        NotificationFacade::assertNotSentTo($user, CustomerNotification::class);
    }

    public function test_mark_read_requires_ownership(): void
    {
        $user = $this->createCustomer();
        $other = $this->createCustomer();
        $notification = Notification::factory()->create(['user_id' => $user->getKey()]);

        $this->service()->markRead($user, $notification);

        $this->assertNotNull($notification->fresh()->read_at);

        $this->expectException(AuthorizationException::class);

        $this->service()->markRead($other, $notification);
    }

    public function test_mark_all_read_only_affects_own_notifications(): void
    {
        $user = $this->createCustomer();
        $other = $this->createCustomer();

        Notification::factory()->count(2)->create(['user_id' => $user->getKey()]);
        Notification::factory()->create(['user_id' => $other->getKey()]);

        $count = $this->service()->markAllRead($user);

        $this->assertSame(2, $count);
        $this->assertSame(0, Notification::query()->where('user_id', $user->getKey())->whereNull('read_at')->count());
        $this->assertSame(1, Notification::query()->where('user_id', $other->getKey())->whereNull('read_at')->count());
    }

    public function test_update_preferences_persists(): void
    {
        $user = $this->createCustomer();

        $this->service()->updatePreferences($user, [
            'in_app' => ['transaction_completed'],
            'email' => ['membership_status_changed'],
        ]);

        $user->refresh();

        $this->assertTrue($user->notificationPreferences()->wantsInApp(NotificationType::TransactionCompleted));
        $this->assertFalse($user->notificationPreferences()->wantsInApp(NotificationType::StampsExpired));
        $this->assertTrue($user->notificationPreferences()->wantsEmail(NotificationType::MembershipStatusChanged));
        $this->assertFalse($user->notificationPreferences()->wantsEmail(NotificationType::TransactionCompleted));
    }
}
