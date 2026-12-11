<?php

namespace App\Domain\Identity\Listeners;

use App\Domain\Audit\ActivityLogger;
use Illuminate\Auth\Events\Login;

class LogSuccessfulLogin
{
    public function __construct(private ActivityLogger $logger) {}

    public function handle(Login $event): void
    {
        $this->logger->log('auth.login', $event->user, null, $event->user, [
            'guard' => $event->guard,
            'platform_role' => $event->user->platform_role?->value,
        ]);
    }
}
