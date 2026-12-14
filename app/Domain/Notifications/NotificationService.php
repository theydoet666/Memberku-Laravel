<?php

namespace App\Domain\Notifications;

use App\Domain\Notifications\Enums\NotificationType;
use App\Models\Business;
use App\Models\Notification;
use App\Models\User;
use App\Notifications\CustomerNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

class NotificationService
{
    /**
     * Create an in-app notification and (optionally) send an email for the
     * recipient, honoring their per-category preferences.
     *
     * `$data` must never contain raw tokens or sensitive identifiers; only
     * opaque references such as member/redemption numbers and counts.
     *
     * @param  array<string, mixed>  $data
     */
    public function dispatch(
        User $recipient,
        NotificationType $type,
        string $title,
        string $body,
        ?Business $business = null,
        array $data = [],
        ?string $url = null,
    ): void {
        $preferences = $recipient->notificationPreferences();

        if ($preferences->wantsInApp($type)) {
            Notification::create([
                'user_id' => $recipient->getKey(),
                'business_id' => $business?->getKey(),
                'type' => $type->value,
                'title' => $title,
                'body' => $body,
                'data' => $data === [] ? null : $data,
                'read_at' => null,
            ]);
        }

        if ($preferences->wantsEmail($type) && $recipient->email !== null) {
            $recipient->notify(new CustomerNotification(
                $type,
                $title,
                $body,
                $business?->name,
                $url,
            ));
        }
    }

    /**
     * Mark a single notification read. Only the recipient may do so.
     */
    public function markRead(User $user, Notification $notification): Notification
    {
        Gate::forUser($user)->authorize('update', $notification);

        if ($notification->isUnread()) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return $notification;
    }

    /**
     * Mark every unread notification of the user as read.
     */
    public function markAllRead(User $user): int
    {
        return Notification::query()
            ->where('user_id', $user->getKey())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    /**
     * Persist an updated preference set for the user.
     *
     * @param  array<string, mixed>  $preferences
     */
    public function updatePreferences(User $user, array $preferences): User
    {
        $value = NotificationPreferences::fromArray($preferences);

        $user->forceFill([
            'notification_preferences' => $value->toArray(),
        ])->save();

        return $user;
    }

    /**
     * Ensure a notification belongs to the user, otherwise deny access.
     */
    public function assertOwnership(User $user, Notification $notification): void
    {
        if ((int) $user->getKey() !== (int) $notification->user_id) {
            throw new AuthorizationException('Notifikasi bukan milik Anda.');
        }
    }
}
