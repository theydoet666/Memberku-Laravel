<?php

namespace Tests\Feature\Notifications;

use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Notifications\NotificationPreferences;
use Tests\TestCase;

class NotificationPreferencesTest extends TestCase
{
    public function test_defaults_enable_every_category_on_both_channels(): void
    {
        $prefs = NotificationPreferences::defaults();

        foreach (NotificationType::categories() as $type) {
            $this->assertTrue($prefs->wantsInApp($type));
            $this->assertTrue($prefs->wantsEmail($type));
        }
    }

    public function test_from_array_reads_enabled_categories(): void
    {
        $prefs = NotificationPreferences::fromArray([
            'in_app' => ['transaction_completed'],
            'email' => [],
        ]);

        $this->assertTrue($prefs->wantsInApp(NotificationType::TransactionCompleted));
        $this->assertFalse($prefs->wantsInApp(NotificationType::StampsExpired));
        $this->assertFalse($prefs->wantsEmail(NotificationType::TransactionCompleted));
    }

    public function test_null_falls_back_to_defaults(): void
    {
        $prefs = NotificationPreferences::fromArray(null);

        $this->assertTrue($prefs->wantsInApp(NotificationType::TransactionCompleted));
        $this->assertTrue($prefs->wantsEmail(NotificationType::TransactionCompleted));
    }

    public function test_unknown_channel_falls_back_to_defaults(): void
    {
        $prefs = NotificationPreferences::fromArray([
            'in_app' => ['bogus'],
            'email' => 'not-an-array',
        ]);

        // Invalid categories are dropped; non-array channel falls back to defaults.
        $this->assertSame([], $prefs->inApp());
        $this->assertTrue($prefs->wantsEmail(NotificationType::TransactionCompleted));
    }

    public function test_toggling_round_trips(): void
    {
        $prefs = NotificationPreferences::defaults()
            ->withInApp(NotificationType::StampsExpired, false)
            ->withEmail(NotificationType::StampsExpired, false);

        $this->assertFalse($prefs->wantsInApp(NotificationType::StampsExpired));
        $this->assertFalse($prefs->wantsEmail(NotificationType::StampsExpired));

        $array = $prefs->toArray();

        $this->assertNotContains('stamps_expired', $array['in_app']);
        $this->assertNotContains('stamps_expired', $array['email']);
        $this->assertContains('transaction_completed', $array['in_app']);
    }
}
