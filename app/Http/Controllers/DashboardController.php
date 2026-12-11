<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Route the account to the correct landing area based on role.
     */
    public function __invoke(Request $request): RedirectResponse|View
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return redirect()->route('platform.dashboard');
        }

        $business = $user->activeBusinesses()->orderBy('name')->first();

        if ($business !== null) {
            return redirect()->route('business.dashboard', $business);
        }

        return view('dashboard', [
            'user' => $user->load('customerProfile'),
        ]);
    }
}
