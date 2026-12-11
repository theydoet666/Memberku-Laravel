<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Tenant\Enums\BusinessStatus;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use Illuminate\View\View;

class PlatformDashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('platform.dashboard', [
            'stats' => [
                'users' => User::query()->count(),
                'businesses' => Business::query()->count(),
                'active_businesses' => Business::query()
                    ->where('status', BusinessStatus::Active->value)
                    ->count(),
            ],
        ]);
    }
}
