<?php

namespace App\Http\Middleware;

use App\Domain\Platform\SubscriptionService;
use App\Models\Business;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBusinessSubscription
{
    public function __construct(private SubscriptionService $subscriptions) {}

    /**
     * Block operational tenant pages when billing has lapsed. The billing page
     * stays reachable so an owner can see status, usage, and renewal guidance.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $business = $request->route('business');

        if (! $business instanceof Business) {
            return $next($request);
        }

        if ($request->routeIs('business.billing*')) {
            return $next($request);
        }

        $subscription = $this->subscriptions->forBusiness($business);

        if (! $subscription->allowsAccess()) {
            abort(403, 'Langganan usaha sedang '.$subscription->status->label()
                .'. Buka halaman langganan untuk melihat status dan menghubungi platform.');
        }

        $request->attributes->set('business_subscription', $subscription);

        return $next($request);
    }
}
