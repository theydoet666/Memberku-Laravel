<?php

namespace App\Domain\Security;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Small helper for rate-limiting sensitive write actions inside Livewire
 * components, where route middleware does not run on subsequent AJAX calls.
 */
final class RateLimitGuard
{
    /**
     * @throws ValidationException
     */
    public function attempt(
        string $action,
        string $scope,
        int $maxAttempts,
        int $decaySeconds,
        string $field,
        string $message,
    ): void {
        $key = 'sensitive:'.$action.':'.$scope;

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                $field => $message.' Coba lagi dalam '.$seconds.' detik.',
            ]);
        }

        RateLimiter::hit($key, $decaySeconds);
    }
}
