<?php

namespace App\Domain\Audit;

use App\Domain\Reporting\ReportFilters;
use App\Models\ActivityLog;
use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class AuditQueryService
{
    /**
     * Scoped query for a tenant's audit logs.
     *
     * @return Builder<ActivityLog>
     */
    public function forBusiness(
        Business $business,
        ReportFilters $filters,
        ?string $action = null,
        ?string $search = null,
    ): Builder {
        [$fromUtc, $toUtc] = $filters->utcRange($business);

        return ActivityLog::query()
            ->with('actor:id,name,email')
            ->where('business_id', $business->getKey())
            ->when($fromUtc !== null, fn (Builder $q) => $q->where('created_at', '>=', $fromUtc))
            ->when($toUtc !== null, fn (Builder $q) => $q->where('created_at', '<=', $toUtc))
            ->when($filters->staffUserId !== null, fn (Builder $q) => $q->where('actor_user_id', $filters->staffUserId))
            ->when($action !== null && $action !== '', fn (Builder $q) => $q->where('action', $action))
            ->when($search !== null && trim($search) !== '', function (Builder $q) use ($search): void {
                $like = '%'.trim($search).'%';
                $q->where(function (Builder $sub) use ($like): void {
                    $sub->where('action', 'like', $like)
                        ->orWhere('subject_type', 'like', $like);
                });
            })
            ->latest('id');
    }

    /**
     * Platform-wide audit query for Super Admin.
     *
     * @return Builder<ActivityLog>
     */
    public function forPlatform(
        ?int $businessId = null,
        ?string $action = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
    ): Builder {
        $fromUtc = $dateFrom !== null && $dateFrom !== ''
            ? CarbonImmutable::parse($dateFrom, 'Asia/Jakarta')->startOfDay()->utc()
            : null;
        $toUtc = $dateTo !== null && $dateTo !== ''
            ? CarbonImmutable::parse($dateTo, 'Asia/Jakarta')->endOfDay()->utc()
            : null;

        return ActivityLog::query()
            ->with(['actor:id,name,email', 'business:id,name,slug'])
            ->when($businessId !== null && $businessId > 0, fn (Builder $q) => $q->where('business_id', $businessId))
            ->when($action !== null && trim($action) !== '', fn (Builder $q) => $q->where('action', 'like', '%'.trim($action).'%'))
            ->when($fromUtc !== null, fn (Builder $q) => $q->where('created_at', '>=', $fromUtc))
            ->when($toUtc !== null, fn (Builder $q) => $q->where('created_at', '<=', $toUtc))
            ->latest('id');
    }
}
