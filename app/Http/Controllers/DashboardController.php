<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Route the account to its unified dashboard.
     *
     * Super admins go to the platform area. Everyone else stays on the account
     * dashboard, which lists their customer memberships and their staff
     * businesses. Staff no longer get force-redirected into a tenant; they get
     * explicit links instead.
     */
    public function __invoke(Request $request): RedirectResponse|View
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return redirect()->route('platform.dashboard');
        }

        return view('dashboard', [
            'user' => $user->load(['customerProfile']),
            'memberships' => $user->memberships()
                ->with(['business', 'loyaltyWallets.program'])
                ->orderByDesc('joined_at')
                ->get(),
            'businesses' => $user->activeBusinesses()->orderBy('name')->get(),
        ]);
    }
}
