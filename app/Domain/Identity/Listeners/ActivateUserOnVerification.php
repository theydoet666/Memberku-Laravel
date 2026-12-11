<?php

namespace App\Domain\Identity\Listeners;

use App\Domain\Identity\Enums\UserStatus;
use Illuminate\Auth\Events\Verified;

class ActivateUserOnVerification
{
    public function handle(Verified $event): void
    {
        if ($event->user->status === UserStatus::Pending) {
            $event->user->forceFill([
                'status' => UserStatus::Active->value,
            ])->save();
        }
    }
}
