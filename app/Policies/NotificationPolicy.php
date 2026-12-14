<?php

namespace App\Policies;

use App\Models\Notification;
use App\Models\User;

class NotificationPolicy
{
    /**
     * Notifications are strictly private to their recipient.
     */
    public function view(User $user, Notification $notification): bool
    {
        return (int) $user->getKey() === (int) $notification->user_id;
    }

    /**
     * Only the recipient may mark a notification read.
     */
    public function update(User $user, Notification $notification): bool
    {
        return (int) $user->getKey() === (int) $notification->user_id;
    }
}
