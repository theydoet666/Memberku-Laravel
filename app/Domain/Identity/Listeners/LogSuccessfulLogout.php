<?php

namespace App\Domain\Identity\Listeners;

use App\Domain\Audit\ActivityLogger;
use Illuminate\Auth\Events\Logout;

class LogSuccessfulLogout
{
    public function __construct(private ActivityLogger $logger) {}

    public function handle(Logout $event): void
    {
        if ($event->user === null) {
            return;
        }

        $this->logger->log('auth.logout', $event->user, null, $event->user, [
            'guard' => $event->guard,
        ]);
    }
}
