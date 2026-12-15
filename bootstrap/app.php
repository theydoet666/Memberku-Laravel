<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureBusinessSubscription;
use App\Http\Middleware\EnsurePlanFeature;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\ResolveBusinessContext;
use App\Http\Middleware\ResolveOnboardingContext;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $trustedProxies = env('TRUSTED_PROXIES');

        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $middleware->trustProxies(at: array_map('trim', explode(',', $trustedProxies)));
        }

        $middleware->web(append: [
            EnsureAccountIsActive::class,
            SecurityHeaders::class,
        ]);

        $middleware->alias([
            'business.context' => ResolveBusinessContext::class,
            'onboarding.context' => ResolveOnboardingContext::class,
            'super.admin' => EnsureSuperAdmin::class,
            'subscription.active' => EnsureBusinessSubscription::class,
            'plan.feature' => EnsurePlanFeature::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
