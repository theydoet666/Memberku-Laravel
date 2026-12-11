<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessStatus;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessCategory;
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
                'categories' => BusinessCategory::query()->count(),
                'pending' => Business::query()->where('status', BusinessStatus::Pending->value)->count(),
                'active' => Business::query()->where('status', BusinessStatus::Active->value)->count(),
                'suspended' => Business::query()->where('status', BusinessStatus::Suspended->value)->count(),
                'archived' => Business::query()->where('status', BusinessStatus::Archived->value)->count(),
            ],
            'recentBusinesses' => Business::query()
                ->with([
                    'category',
                    'businessUsers' => fn ($query) => $query
                        ->where('role', BusinessRole::Owner->value)
                        ->with('user'),
                ])
                ->latest('id')
                ->limit(5)
                ->get(),
        ]);
    }
}
