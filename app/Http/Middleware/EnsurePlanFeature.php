<?php

namespace App\Http\Middleware;

use App\Domain\Platform\Enums\PlanFeature;
use App\Domain\Platform\SubscriptionService;
use App\Models\Business;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlanFeature
{
    public function __construct(private SubscriptionService $subscriptions) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $business = $request->route('business');

        if (! $business instanceof Business) {
            return $next($request);
        }

        $target = PlanFeature::tryFrom($feature);

        if ($target === null) {
            abort(500, 'Fitur paket tidak dikenal: '.$feature);
        }

        $subscription = $this->subscriptions->forBusiness($business);

        if (! $subscription->allowsAccess()) {
            abort(403, 'Langganan usaha sedang '.$subscription->status->label().'.');
        }

        $plan = $subscription->plan;

        if ($plan === null || ! $plan->hasFeature($target)) {
            abort(403, 'Fitur '.$target->label().' tidak tersedia pada paket '
                .($plan?->name ?? 'saat ini').'.');
        }

        return $next($request);
    }
}
