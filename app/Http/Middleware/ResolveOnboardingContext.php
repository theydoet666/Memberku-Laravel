<?php

namespace App\Http\Middleware;

use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Models\Business;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveOnboardingContext
{
    /**
     * The onboarding area is limited to the business owner while the tenant is
     * pending activation (or already active). Suspended and archived tenants
     * are frozen even for the owner.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $business = $request->route('business');

        if (! $business instanceof Business) {
            abort(404);
        }

        $user = $request->user();

        if ($user === null) {
            abort(401);
        }

        if ($business->isSuspended() || $business->isArchived()) {
            abort(403);
        }

        $membership = $user->businessUsers()
            ->where('business_id', $business->getKey())
            ->where('status', BusinessUserStatus::Active->value)
            ->where('role', BusinessRole::Owner->value)
            ->first();

        if ($membership === null) {
            abort(403);
        }

        app()->instance(BusinessContext::class, new BusinessContext($business, $membership));

        $request->session()->put('current_business_id', $business->getKey());

        return $next($request);
    }
}
