<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Tenant\BusinessContextResolver;
use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BusinessEntryController extends Controller
{
    /**
     * Enter the last used business, or the first active membership.
     *
     * Session state is only a hint: the resolver re-validates membership and
     * business status on every request. A stale or tampered business id is
     * rejected rather than silently switching tenants.
     */
    public function __invoke(Request $request, BusinessContextResolver $resolver): RedirectResponse
    {
        $user = $request->user();

        $sessionBusinessId = $request->session()->get('current_business_id');

        if ($sessionBusinessId !== null) {
            $business = Business::query()->find($sessionBusinessId);

            if ($business !== null) {
                $resolver->resolve($user, $business);

                return redirect()->route('business.dashboard', $business);
            }

            $request->session()->forget('current_business_id');
        }

        $business = $user->activeBusinesses()->orderBy('name')->first();

        if ($business === null) {
            return redirect()->route('dashboard');
        }

        return redirect()->route('business.dashboard', $business);
    }
}
