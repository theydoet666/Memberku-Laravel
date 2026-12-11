<?php

namespace App\Http\Middleware;

use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\BusinessContextResolver;
use App\Models\Business;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveBusinessContext
{
    public function __construct(private BusinessContextResolver $resolver) {}

    /**
     * Resolve the active tenant from the route model and the user's membership.
     *
     * The route slug is only an address. Authorization always comes from an
     * active business_users row owned by the authenticated user.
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

        $context = $this->resolver->resolve($user, $business);

        app()->instance(BusinessContext::class, $context);

        $request->session()->put('current_business_id', $business->getKey());

        return $next($request);
    }
}
