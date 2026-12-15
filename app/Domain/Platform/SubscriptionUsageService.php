<?php

namespace App\Domain\Platform;

use App\Domain\Loyalty\Enums\ProgramStatus;
use App\Domain\Membership\Enums\MembershipStatus;
use App\Domain\Platform\Enums\UsageMetric;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Models\Business;
use App\Models\BusinessSubscription;
use App\Models\BusinessUser;
use App\Models\LoyaltyProgram;
use App\Models\Membership;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionUsageCounter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionUsageService
{
    public function __construct(private SubscriptionService $subscriptions) {}

    public function subscription(Business $business): BusinessSubscription
    {
        return $this->subscriptions->forBusiness($business);
    }

    public function plan(Business $business): SubscriptionPlan
    {
        return $this->subscriptions->planFor($business);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function period(BusinessSubscription $subscription): array
    {
        $start = $subscription->current_period_start !== null
            ? CarbonImmutable::parse($subscription->current_period_start)->startOfDay()
            : CarbonImmutable::now()->startOfMonth();

        $end = $subscription->current_period_end !== null
            ? CarbonImmutable::parse($subscription->current_period_end)->endOfDay()
            : CarbonImmutable::now()->endOfMonth();

        return [$start, $end];
    }

    public function used(Business $business, UsageMetric $metric): int
    {
        return match ($metric) {
            UsageMetric::Staff => $this->staffCount($business),
            UsageMetric::Member => $this->memberCount($business),
            UsageMetric::Program => $this->programCount($business),
            UsageMetric::Transaction => $this->transactionCount($business),
        };
    }

    public function limit(Business $business, UsageMetric $metric): ?int
    {
        return $this->plan($business)->limitFor($metric);
    }

    public function snapshot(Business $business): SubscriptionUsage
    {
        $subscription = $this->subscription($business);
        $plan = $subscription->plan ?? $this->subscriptions->defaultPlan();
        [$start, $end] = $this->period($subscription);

        $used = [];
        $limits = [];

        foreach (UsageMetric::cases() as $metric) {
            $used[$metric->value] = $this->used($business, $metric);
            $limits[$metric->value] = $plan->limitFor($metric);
        }

        return new SubscriptionUsage($subscription, $plan, $start, $end, $used, $limits);
    }

    /**
     * Enforce a seat/record quota before inserting a new row. The subscription
     * row is locked so two requests cannot both pass the final available seat.
     */
    public function assertCanAdd(Business $business, UsageMetric $metric): void
    {
        DB::transaction(function () use ($business, $metric): void {
            $subscription = BusinessSubscription::query()
                ->where('business_id', $business->getKey())
                ->lockForUpdate()
                ->first();

            if ($subscription === null) {
                $subscription = $this->subscription($business);
            }

            $plan = $subscription->plan ?? $this->subscriptions->defaultPlan();
            $limit = $plan->limitFor($metric);

            if ($limit === null) {
                return;
            }

            $used = $this->used($business, $metric);

            if ($used >= $limit) {
                $this->failLimit($metric, $limit, $used);
            }
        });
    }

    public function assertCanAddStaff(Business $business): void
    {
        $this->assertCanAdd($business, UsageMetric::Staff);
    }

    public function assertCanAddMember(Business $business): void
    {
        $this->assertCanAdd($business, UsageMetric::Member);
    }

    public function assertCanAddProgram(Business $business): void
    {
        $this->assertCanAdd($business, UsageMetric::Program);
    }

    /**
     * Check and consume one unit of monthly transaction volume. This must run
     * inside the same database transaction as transaction completion so a
     * rollback also releases the quota unit.
     */
    public function consumeTransaction(Business $business): int
    {
        return DB::transaction(function () use ($business): int {
            $subscription = BusinessSubscription::query()
                ->where('business_id', $business->getKey())
                ->lockForUpdate()
                ->first();

            if ($subscription === null) {
                $subscription = $this->subscription($business);
            }

            $plan = $subscription->plan ?? $this->subscriptions->defaultPlan();
            $limit = $plan->limitFor(UsageMetric::Transaction);
            [$start, $end] = $this->period($subscription);

            $counter = SubscriptionUsageCounter::query()
                ->where('business_id', $business->getKey())
                ->where('metric', UsageMetric::Transaction->value)
                ->whereDate('period_start', $start->toDateString())
                ->lockForUpdate()
                ->first();

            if ($counter === null) {
                $counter = SubscriptionUsageCounter::create([
                    'business_id' => $business->getKey(),
                    'metric' => UsageMetric::Transaction->value,
                    'period_start' => $start->toDateString(),
                    'period_end' => $end->toDateString(),
                    'used_value' => 0,
                ]);
            }

            $used = (int) $counter->used_value;

            if ($limit !== null && $used >= $limit) {
                $this->failLimit(UsageMetric::Transaction, $limit, $used);
            }

            $counter->forceFill([
                'period_end' => $end->toDateString(),
                'used_value' => $used + 1,
            ])->save();

            return $used + 1;
        });
    }

    public function transactionCount(Business $business): int
    {
        $subscription = $this->subscription($business);
        [$start] = $this->period($subscription);

        $counter = SubscriptionUsageCounter::query()
            ->where('business_id', $business->getKey())
            ->where('metric', UsageMetric::Transaction->value)
            ->whereDate('period_start', $start->toDateString())
            ->first();

        return (int) ($counter?->used_value ?? 0);
    }

    private function staffCount(Business $business): int
    {
        return BusinessUser::query()
            ->where('business_id', $business->getKey())
            ->where('role', '!=', BusinessRole::Owner->value)
            ->whereIn('status', [
                BusinessUserStatus::Active->value,
                BusinessUserStatus::Invited->value,
            ])
            ->count();
    }

    private function memberCount(Business $business): int
    {
        return Membership::query()
            ->where('business_id', $business->getKey())
            ->where('status', '!=', MembershipStatus::Cancelled->value)
            ->count();
    }

    private function programCount(Business $business): int
    {
        return LoyaltyProgram::query()
            ->where('business_id', $business->getKey())
            ->where('status', '!=', ProgramStatus::Ended->value)
            ->count();
    }

    private function failLimit(UsageMetric $metric, int $limit, int $used): never
    {
        throw ValidationException::withMessages([
            'plan' => 'Kuota '.$metric->label().' paket tercapai ('.$used.'/'.$limit.')'
                .'. Tingkatkan paket untuk menambah kapasitas.',
        ]);
    }
}
