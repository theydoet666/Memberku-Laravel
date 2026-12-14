<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Reporting\ReportFilters;
use App\Domain\Reporting\ReportingService;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\View\View;

class BusinessDashboardController extends Controller
{
    public function __invoke(Business $business, BusinessContext $context, ReportingService $reporting): View
    {
        $members = $context->can(Permission::StaffView)
            ? $context->business->businessUsers()->with('user')->orderBy('id')->get()
            : collect();

        $summary = null;
        if ($context->can(Permission::ReportView)) {
            $tz = $context->business->timezone ?: 'Asia/Jakarta';
            $today = now($tz);
            $filters = ReportFilters::fromArray([
                'date_from' => $today->copy()->subDays(29)->format('Y-m-d'),
                'date_to' => $today->format('Y-m-d'),
            ]);
            $summary = $reporting->summary($context->business, $filters);
        }

        return view('business.dashboard', [
            'context' => $context,
            'members' => $members,
            'summary' => $summary,
        ]);
    }
}
