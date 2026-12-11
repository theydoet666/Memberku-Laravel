<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Tenant\BusinessContextResolver;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessStatus;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BusinessEntryController extends Controller
{
    /**
     * Enter the last used business, or the first active membership.
     *
     * Session state is only a hint: the resolver re-validates membership and
     * business status on every request. A stale or tampered business id is
     * rejected rather than silently switching tenants. Owners without an
     * active tenant are routed to onboarding instead of a dead end.
     */
    public function __invoke(Request $request, BusinessContextResolver $resolver): RedirectResponse
    {
        $user = $request->user();

        $sessionBusinessId = $request->session()->get('current_business_id');

        if ($sessionBusinessId !== null) {
            $business = Business::query()->find($sessionBusinessId);

            if ($business !== null && $business->isPending() && $this->isOwner($user, $business)) {
                return redirect()->route('business.onboarding', $business);
            }

            if ($business !== null && $business->isActive()) {
                $resolver->resolve($user, $business);

                return redirect()->route('business.dashboard', $business);
            }

            $request->session()->forget('current_business_id');
        }

        $business = $user->activeBusinesses()->orderBy('name')->first();

        if ($business !== null) {
            return redirect()->route('business.dashboard', $business);
        }

        $pending = $user->businesses()
            ->wherePivot('status', BusinessUserStatus::Active->value)
            ->wherePivot('role', BusinessRole::Owner->value)
            ->where('businesses.status', BusinessStatus::Pending->value)
            ->orderBy('name')
            ->first();

        if ($pending !== null) {
            return redirect()->route('business.onboarding', $pending);
        }

        return redirect()->route('dashboard');
    }

    private function isOwner(User $user, Business $business): bool
    {
        return $business->businessUsers()
            ->where('user_id', $user->getKey())
            ->where('role', BusinessRole::Owner->value)
            ->where('status', BusinessUserStatus::Active->value)
            ->exists();
    }
}
