<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\View\View;

class BusinessDashboardController extends Controller
{
    public function __invoke(Business $business, BusinessContext $context): View
    {
        $members = $context->can(Permission::StaffView)
            ? $context->business->businessUsers()->with('user')->orderBy('id')->get()
            : collect();

        return view('business.dashboard', [
            'context' => $context,
            'members' => $members,
        ]);
    }
}
