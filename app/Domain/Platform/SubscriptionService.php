<?php

namespace App\Domain\Platform;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Notifications\NotificationService;
use App\Domain\Platform\Enums\BillingInterval;
use App\Domain\Platform\Enums\PlanFeature;
use App\Domain\Platform\Enums\SubscriptionEventSource;
use App\Domain\Platform\Enums\SubscriptionEventType;
use App\Domain\Platform\Enums\SubscriptionStatus;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Models\Business;
use App\Models\BusinessSubscription;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SubscriptionService
{
    public function __construct(
        private ActivityLogger $logger,
        private NotificationService $notifications,
    ) {}

    public function defaultPlan(): SubscriptionPlan
    {
        $plan = SubscriptionPlan::query()
            ->active()
            ->where('is_default', true)
            ->first()
            ?? SubscriptionPlan::query()->active()->orderBy('sort_order')->orderBy('id')->first();

        if ($plan === null) {
            throw new RuntimeException('Belum ada paket langganan aktif. Jalankan migration atau buat paket default.');
        }

        return $plan;
    }

    /**
     * Ensure every business has exactly one current subscription. New tenants
     * receive a trial for the default plan; grandfathered tenants are backfilled
     * by the migration.
     */
    public function provision(Business $business, ?User $actor = null): BusinessSubscription
    {
        $existing = BusinessSubscription::query()
            ->where('business_id', $business->getKey())
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return DB::transaction(fn (): BusinessSubscription => $this->createInitialSubscription($business, $actor));
        } catch (QueryException $exception) {
            $existing = BusinessSubscription::query()
                ->where('business_id', $business->getKey())
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            throw $exception;
        }
    }

    public function forBusiness(Business $business): BusinessSubscription
    {
        return $this->provision($business);
    }

    public function planFor(Business $business): SubscriptionPlan
    {
        return $this->forBusiness($business)->plan ?? $this->defaultPlan();
    }

    public function hasFeature(Business $business, PlanFeature|string $feature): bool
    {
        $plan = $this->forBusiness($business)->plan;

        return $plan !== null && $plan->hasFeature($feature);
    }

    public function changePlan(
        BusinessSubscription $subscription,
        SubscriptionPlan $plan,
        User $actor,
        ?string $idempotencyKey = null,
    ): BusinessSubscription {
        if (! $plan->is_active) {
            throw ValidationException::withMessages([
                'plan' => 'Paket tujuan tidak aktif.',
            ]);
        }

        if ($this->eventAlreadyRecorded($subscription, $idempotencyKey)) {
            return $subscription->refresh();
        }

        if ((int) $subscription->subscription_plan_id === (int) $plan->getKey()) {
            return $subscription;
        }

        $updated = DB::transaction(function () use ($subscription, $plan, $actor, $idempotencyKey): BusinessSubscription {
            $locked = BusinessSubscription::query()
                ->whereKey($subscription->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $previousPlan = $locked->plan;
            $locked->forceFill(['subscription_plan_id' => $plan->getKey()])->save();

            $this->recordEvent(
                $locked,
                SubscriptionEventType::PlanChanged,
                $actor,
                source: SubscriptionEventSource::Manual,
                idempotencyKey: $idempotencyKey,
                metadata: [
                    'from_plan' => $previousPlan?->code,
                    'to_plan' => $plan->code,
                ],
            );

            $this->logger->log('platform.subscription_plan_changed', $actor, $locked->business, $locked, [
                'from_plan' => $previousPlan?->code,
                'to_plan' => $plan->code,
            ]);

            return $locked->refresh();
        });

        return $updated;
    }

    public function changeStatus(
        BusinessSubscription $subscription,
        SubscriptionStatus $target,
        ?User $actor = null,
        ?string $reason = null,
        ?string $idempotencyKey = null,
        SubscriptionEventSource $source = SubscriptionEventSource::Manual,
    ): BusinessSubscription {
        if ($this->eventAlreadyRecorded($subscription, $idempotencyKey)) {
            return $subscription->refresh();
        }

        if ($subscription->status === $target) {
            return $subscription;
        }

        if (! $subscription->status->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => 'Status langganan tidak dapat diubah dari '
                    .$subscription->status->label().' ke '.$target->label().'.',
            ]);
        }

        $updated = DB::transaction(function () use ($subscription, $target, $actor, $reason, $idempotencyKey, $source): BusinessSubscription {
            $locked = BusinessSubscription::query()
                ->whereKey($subscription->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $previous = $locked->status;

            if ($previous === $target) {
                return $locked;
            }

            if (! $previous->canTransitionTo($target)) {
                throw ValidationException::withMessages([
                    'status' => 'Status langganan sudah berubah. Muat ulang halaman dan coba lagi.',
                ]);
            }

            $locked->forceFill([
                ...$this->lifecycleAttributes($locked, $previous, $target),
                'status' => $target->value,
            ])->save();

            $this->recordEvent(
                $locked,
                $this->eventTypeFor($previous, $target),
                $actor,
                from: $previous,
                to: $target,
                source: $source,
                idempotencyKey: $idempotencyKey,
                metadata: array_filter([
                    'reason' => $reason,
                    'plan' => $locked->plan?->code,
                ], static fn (mixed $value): bool => $value !== null && $value !== ''),
            );

            $this->logger->log('platform.subscription_status_changed', $actor, $locked->business, $locked, [
                'from' => $previous->value,
                'to' => $target->value,
                'reason' => $reason,
                'source' => $source->value,
            ]);

            return $locked->refresh();
        });

        $this->notifyOwners($updated, $target);

        return $updated;
    }

    public function renew(
        BusinessSubscription $subscription,
        User $actor,
        ?string $idempotencyKey = null,
    ): BusinessSubscription {
        if ($this->eventAlreadyRecorded($subscription, $idempotencyKey)) {
            return $subscription->refresh();
        }

        $updated = DB::transaction(function () use ($subscription, $actor, $idempotencyKey): BusinessSubscription {
            $locked = BusinessSubscription::query()
                ->whereKey($subscription->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $plan = $locked->plan;
            $start = CarbonImmutable::now();
            $end = $this->periodEnd($plan->billing_interval, $start);
            $previous = $locked->status;

            $locked->forceFill([
                'status' => SubscriptionStatus::Active->value,
                'current_period_start' => $start->toDateString(),
                'current_period_end' => $end->toDateString(),
                'cancel_at_period_end' => false,
                'past_due_at' => null,
                'grace_ends_at' => null,
                'suspended_at' => null,
                'cancelled_at' => null,
                'ended_at' => null,
                'trial_ends_at' => null,
            ])->save();

            $this->recordEvent(
                $locked,
                SubscriptionEventType::Renewed,
                $actor,
                from: $previous,
                to: SubscriptionStatus::Active,
                source: SubscriptionEventSource::Manual,
                idempotencyKey: $idempotencyKey,
                metadata: [
                    'period_start' => $start->toDateString(),
                    'period_end' => $end->toDateString(),
                ],
            );

            $this->logger->log('platform.subscription_renewed', $actor, $locked->business, $locked, [
                'from' => $previous->value,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
            ]);

            return $locked->refresh();
        });

        $this->notifyOwners($updated, SubscriptionStatus::Active);

        return $updated;
    }

    public function scheduleCancellation(BusinessSubscription $subscription, User $actor): BusinessSubscription
    {
        if (! in_array($subscription->status, [SubscriptionStatus::Trial, SubscriptionStatus::Active, SubscriptionStatus::PastDue], true)) {
            throw ValidationException::withMessages([
                'status' => 'Pembatalan hanya dapat dijadwalkan untuk langganan yang masih berjalan.',
            ]);
        }

        if ($subscription->cancel_at_period_end) {
            return $subscription;
        }

        return DB::transaction(function () use ($subscription, $actor): BusinessSubscription {
            $locked = BusinessSubscription::query()
                ->whereKey($subscription->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $locked->forceFill(['cancel_at_period_end' => true])->save();

            $this->recordEvent(
                $locked,
                SubscriptionEventType::CancelScheduled,
                $actor,
                from: $locked->status,
                to: $locked->status,
                source: SubscriptionEventSource::Manual,
                metadata: ['period_end' => $locked->current_period_end?->toDateString()],
            );

            $this->logger->log('platform.subscription_cancel_scheduled', $actor, $locked->business, $locked, [
                'period_end' => $locked->current_period_end?->toDateString(),
            ]);

            return $locked->refresh();
        });
    }

    public function clearScheduledCancellation(BusinessSubscription $subscription, User $actor): BusinessSubscription
    {
        if (! $subscription->cancel_at_period_end) {
            return $subscription;
        }

        return DB::transaction(function () use ($subscription, $actor): BusinessSubscription {
            $locked = BusinessSubscription::query()
                ->whereKey($subscription->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $locked->forceFill(['cancel_at_period_end' => false])->save();

            $this->recordEvent(
                $locked,
                SubscriptionEventType::CancellationCleared,
                $actor,
                from: $locked->status,
                to: $locked->status,
                source: SubscriptionEventSource::Manual,
            );

            $this->logger->log('platform.subscription_cancel_cleared', $actor, $locked->business, $locked);

            return $locked->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateBillingDetails(BusinessSubscription $subscription, User $actor, array $data): BusinessSubscription
    {
        $validated = Validator::make($data, [
            'billing_provider' => ['nullable', 'string', 'max:40'],
            'external_customer_id' => ['nullable', 'string', 'max:190'],
            'external_subscription_id' => ['nullable', 'string', 'max:190'],
            'billing_notes' => ['nullable', 'string', 'max:2000'],
        ])->validate();

        return DB::transaction(function () use ($subscription, $actor, $validated): BusinessSubscription {
            $locked = BusinessSubscription::query()
                ->whereKey($subscription->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $locked->forceFill([
                'billing_provider' => $validated['billing_provider'] ?? null,
                'external_customer_id' => $validated['external_customer_id'] ?? null,
                'external_subscription_id' => $validated['external_subscription_id'] ?? null,
                'billing_notes' => $validated['billing_notes'] ?? null,
            ])->save();

            $this->recordEvent(
                $locked,
                SubscriptionEventType::BillingDetailsUpdated,
                $actor,
                from: $locked->status,
                to: $locked->status,
                source: SubscriptionEventSource::Manual,
            );

            $this->logger->log('platform.subscription_billing_updated', $actor, $locked->business, $locked, [
                'billing_provider' => $locked->billing_provider,
            ]);

            return $locked->refresh();
        });
    }

    /**
     * Advance trial, period, grace, and cancellation time boundaries. This is
     * safe to run repeatedly; each transition is guarded by the current status.
     *
     * @return array{trial_expired: int, past_due: int, cancelled: int, suspended: int}
     */
    public function processDue(?CarbonInterface $now = null): array
    {
        $now = $now !== null ? CarbonImmutable::instance($now) : CarbonImmutable::now();
        $counts = [
            'trial_expired' => 0,
            'past_due' => 0,
            'cancelled' => 0,
            'suspended' => 0,
        ];

        BusinessSubscription::query()
            ->where('status', SubscriptionStatus::Trial->value)
            ->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '<=', $now)
            ->orderBy('id')
            ->chunkById(100, function ($subscriptions) use (&$counts): void {
                foreach ($subscriptions as $subscription) {
                    $this->changeStatus(
                        $subscription,
                        SubscriptionStatus::Expired,
                        null,
                        'Masa percobaan berakhir',
                        null,
                        SubscriptionEventSource::Command,
                    );
                    $counts['trial_expired']++;
                }
            });

        BusinessSubscription::query()
            ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::PastDue->value])
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '<=', $now->toDateString())
            ->orderBy('id')
            ->chunkById(100, function ($subscriptions) use (&$counts): void {
                foreach ($subscriptions as $subscription) {
                    if ($subscription->cancel_at_period_end) {
                        $this->changeStatus(
                            $subscription,
                            SubscriptionStatus::Cancelled,
                            null,
                            'Pembatalan terjadwal pada akhir periode',
                            null,
                            SubscriptionEventSource::Command,
                        );
                        $counts['cancelled']++;

                        continue;
                    }

                    if ($subscription->status === SubscriptionStatus::Active) {
                        $this->changeStatus(
                            $subscription,
                            SubscriptionStatus::PastDue,
                            null,
                            'Periode berakhir dan pembayaran belum dikonfirmasi',
                            null,
                            SubscriptionEventSource::Command,
                        );
                        $counts['past_due']++;
                    }
                }
            });

        BusinessSubscription::query()
            ->where('status', SubscriptionStatus::PastDue->value)
            ->whereNotNull('grace_ends_at')
            ->where('grace_ends_at', '<=', $now)
            ->orderBy('id')
            ->chunkById(100, function ($subscriptions) use (&$counts): void {
                foreach ($subscriptions as $subscription) {
                    $this->changeStatus(
                        $subscription,
                        SubscriptionStatus::Suspended,
                        null,
                        'Masa tenggang pembayaran berakhir',
                        null,
                        SubscriptionEventSource::Command,
                    );
                    $counts['suspended']++;
                }
            });

        return $counts;
    }

    private function createInitialSubscription(Business $business, ?User $actor): BusinessSubscription
    {
        $plan = $this->defaultPlan();
        $start = CarbonImmutable::now();
        $trialEndsAt = $plan->trial_days > 0 ? $start->addDays($plan->trial_days) : null;
        $periodEnd = $trialEndsAt ?? $this->periodEnd($plan->billing_interval, $start);
        $status = $trialEndsAt !== null ? SubscriptionStatus::Trial : SubscriptionStatus::Active;

        $subscription = BusinessSubscription::create([
            'business_id' => $business->getKey(),
            'subscription_plan_id' => $plan->getKey(),
            'status' => $status->value,
            'trial_ends_at' => $trialEndsAt,
            'current_period_start' => $start->toDateString(),
            'current_period_end' => $periodEnd->toDateString(),
        ]);

        $this->recordEvent(
            $subscription,
            $status === SubscriptionStatus::Trial ? SubscriptionEventType::TrialStarted : SubscriptionEventType::Activated,
            $actor,
            to: $status,
            source: $actor === null ? SubscriptionEventSource::System : SubscriptionEventSource::Manual,
            metadata: [
                'plan' => $plan->code,
                'trial_ends_at' => $trialEndsAt?->toIso8601String(),
                'period_end' => $periodEnd->toDateString(),
            ],
        );

        return $subscription->refresh();
    }

    /**
     * @return array<string, mixed>
     */
    private function lifecycleAttributes(
        BusinessSubscription $subscription,
        SubscriptionStatus $from,
        SubscriptionStatus $to,
    ): array {
        return match ($to) {
            SubscriptionStatus::Active => [
                'cancel_at_period_end' => false,
                'past_due_at' => null,
                'grace_ends_at' => null,
                'suspended_at' => null,
                'cancelled_at' => null,
                'ended_at' => null,
                'trial_ends_at' => null,
                ...$this->renewedPeriodAttributes($subscription, $from),
            ],
            SubscriptionStatus::PastDue => [
                'past_due_at' => now(),
                'grace_ends_at' => now()->addDays((int) config('platform.past_due_grace_days', 7)),
                'suspended_at' => null,
            ],
            SubscriptionStatus::Suspended => [
                'suspended_at' => now(),
            ],
            SubscriptionStatus::Cancelled => [
                'cancelled_at' => now(),
                'cancel_at_period_end' => false,
            ],
            SubscriptionStatus::Expired => [
                'ended_at' => now(),
            ],
            SubscriptionStatus::Trial => [
                'trial_ends_at' => $subscription->trial_ends_at ?? now()->addDays(14),
            ],
        };
    }

    /**
     * When a lapsed subscription becomes active again, start a fresh billing
     * period. Reactivating from past due/suspended keeps the current period.
     *
     * @return array<string, string|null>
     */
    private function renewedPeriodAttributes(BusinessSubscription $subscription, SubscriptionStatus $from): array
    {
        $needsNewPeriod = in_array($from, [SubscriptionStatus::Expired, SubscriptionStatus::Cancelled], true)
            || $subscription->current_period_end === null
            || $subscription->current_period_end->isPast();

        if (! $needsNewPeriod) {
            return [];
        }

        $start = CarbonImmutable::now();
        $end = $this->periodEnd($subscription->plan?->billing_interval ?? BillingInterval::Monthly, $start);

        return [
            'current_period_start' => $start->toDateString(),
            'current_period_end' => $end->toDateString(),
        ];
    }

    private function eventTypeFor(SubscriptionStatus $from, SubscriptionStatus $to): SubscriptionEventType
    {
        return match ($to) {
            SubscriptionStatus::Active => in_array($from, [SubscriptionStatus::Trial, SubscriptionStatus::Expired, SubscriptionStatus::Cancelled], true)
                ? SubscriptionEventType::Activated
                : SubscriptionEventType::Reactivated,
            SubscriptionStatus::PastDue => SubscriptionEventType::PastDue,
            SubscriptionStatus::Suspended => SubscriptionEventType::Suspended,
            SubscriptionStatus::Cancelled => SubscriptionEventType::Cancelled,
            SubscriptionStatus::Expired => SubscriptionEventType::Expired,
            SubscriptionStatus::Trial => SubscriptionEventType::TrialStarted,
        };
    }

    private function recordEvent(
        BusinessSubscription $subscription,
        SubscriptionEventType $type,
        ?User $actor,
        ?SubscriptionStatus $from = null,
        ?SubscriptionStatus $to = null,
        SubscriptionEventSource $source = SubscriptionEventSource::Manual,
        ?string $idempotencyKey = null,
        array $metadata = [],
    ): SubscriptionEvent {
        return SubscriptionEvent::create([
            'business_id' => $subscription->business_id,
            'business_subscription_id' => $subscription->getKey(),
            'event_type' => $type->value,
            'from_status' => $from?->value,
            'to_status' => $to?->value,
            'source' => $source->value,
            'idempotency_key' => $idempotencyKey,
            'metadata' => $metadata === [] ? null : $metadata,
            'actor_user_id' => $actor?->getKey(),
            'occurred_at' => now(),
        ]);
    }

    private function eventAlreadyRecorded(BusinessSubscription $subscription, ?string $idempotencyKey): bool
    {
        if ($idempotencyKey === null || $idempotencyKey === '') {
            return false;
        }

        return SubscriptionEvent::query()
            ->where('business_id', $subscription->business_id)
            ->where('idempotency_key', $idempotencyKey)
            ->exists();
    }

    private function notifyOwners(BusinessSubscription $subscription, SubscriptionStatus $status): void
    {
        $business = $subscription->business;

        if ($business === null) {
            return;
        }

        $owners = $business->businessUsers()
            ->where('role', BusinessRole::Owner->value)
            ->where('status', BusinessUserStatus::Active->value)
            ->with('user')
            ->get();

        $body = 'Status langganan '.$business->name.' kini '.$status->label()
            .' pada paket '.($subscription->plan?->name ?? 'default').'. '.$status->description();

        foreach ($owners as $owner) {
            if ($owner->user === null) {
                continue;
            }

            $this->notifications->dispatch(
                $owner->user,
                NotificationType::SubscriptionStatusChanged,
                'Status langganan diperbarui',
                $body,
                $business,
                [
                    'status' => $status->value,
                    'plan' => $subscription->plan?->code,
                    'period_end' => $subscription->current_period_end?->toDateString(),
                ],
                route('business.billing', $business),
            );
        }
    }

    private function periodEnd(BillingInterval $interval, CarbonInterface $start): CarbonImmutable
    {
        $start = CarbonImmutable::instance($start);

        return $interval === BillingInterval::Yearly
            ? $start->addYearNoOverflow()
            : $start->addMonthNoOverflow();
    }
}
