<?php

namespace App\Domain\Platform;

use App\Domain\Platform\Enums\UsageMetric;
use App\Models\BusinessSubscription;
use App\Models\SubscriptionPlan;
use Carbon\CarbonInterface;

final class SubscriptionUsage
{
    /**
     * @param  array<string, int>  $used
     * @param  array<string, int|null>  $limits
     */
    public function __construct(
        public BusinessSubscription $subscription,
        public SubscriptionPlan $plan,
        public CarbonInterface $periodStart,
        public CarbonInterface $periodEnd,
        private array $used,
        private array $limits,
    ) {}

    public function used(UsageMetric $metric): int
    {
        return (int) ($this->used[$metric->value] ?? 0);
    }

    public function limit(UsageMetric $metric): ?int
    {
        $value = $this->limits[$metric->value] ?? null;

        return $value === null ? null : (int) $value;
    }

    public function remaining(UsageMetric $metric): ?int
    {
        $limit = $this->limit($metric);

        return $limit === null ? null : max(0, $limit - $this->used($metric));
    }

    public function percent(UsageMetric $metric): ?float
    {
        $limit = $this->limit($metric);

        if ($limit === null || $limit <= 0) {
            return $limit === 0 ? 100.0 : null;
        }

        return round(min(100, ($this->used($metric) / $limit) * 100), 1);
    }

    public function isAtLimit(UsageMetric $metric): bool
    {
        $limit = $this->limit($metric);

        return $limit !== null && $this->used($metric) >= $limit;
    }

    public function isNearLimit(UsageMetric $metric): bool
    {
        $percent = $this->percent($metric);

        return $percent !== null && $percent >= 80 && ! $this->isAtLimit($metric);
    }

    /**
     * @return list<array{metric: UsageMetric, used: int, limit: int|null, remaining: int|null, percent: float|null, at_limit: bool}>
     */
    public function entries(): array
    {
        return array_map(function (UsageMetric $metric): array {
            return [
                'metric' => $metric,
                'used' => $this->used($metric),
                'limit' => $this->limit($metric),
                'remaining' => $this->remaining($metric),
                'percent' => $this->percent($metric),
                'at_limit' => $this->isAtLimit($metric),
            ];
        }, UsageMetric::cases());
    }
}
