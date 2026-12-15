<?php

namespace App\Domain\Platform;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Platform\Enums\BillingInterval;
use App\Domain\Platform\Enums\PlanFeature;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SubscriptionPlanService
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): SubscriptionPlan
    {
        $attributes = $this->validatedAttributes($data);

        return DB::transaction(function () use ($actor, $attributes): SubscriptionPlan {
            if ($attributes['is_default']) {
                SubscriptionPlan::query()->update(['is_default' => false]);
            }

            $plan = SubscriptionPlan::create([
                ...$attributes,
                'currency' => strtoupper($attributes['currency']),
                'features' => $this->normalizeFeatures($attributes['features'] ?? []),
            ]);

            $this->logger->log('platform.subscription_plan_created', $actor, null, $plan, [
                'code' => $plan->code,
                'name' => $plan->name,
                'is_default' => $plan->is_default,
            ]);

            return $plan->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(SubscriptionPlan $plan, User $actor, array $data): SubscriptionPlan
    {
        $attributes = $this->validatedAttributes($data, $plan);

        if ($plan->is_default && (! $attributes['is_default'] || ! $attributes['is_active'])) {
            throw ValidationException::withMessages([
                'plan' => 'Paket default harus tetap aktif dan tidak dapat dilepas status default-nya.',
            ]);
        }

        return DB::transaction(function () use ($plan, $actor, $attributes): SubscriptionPlan {
            if ($attributes['is_default']) {
                SubscriptionPlan::query()
                    ->whereKeyNot($plan->getKey())
                    ->update(['is_default' => false]);
            }

            $plan->fill([
                ...$attributes,
                'currency' => strtoupper($attributes['currency']),
                'features' => $this->normalizeFeatures($attributes['features'] ?? []),
            ])->save();

            $this->logger->log('platform.subscription_plan_updated', $actor, null, $plan, [
                'code' => $plan->code,
                'name' => $plan->name,
                'is_default' => $plan->is_default,
                'is_active' => $plan->is_active,
            ]);

            return $plan->refresh();
        });
    }

    public function setActive(SubscriptionPlan $plan, User $actor, bool $active): SubscriptionPlan
    {
        if (! $active && $plan->is_default) {
            throw ValidationException::withMessages([
                'plan' => 'Paket default tidak dapat dinonaktifkan.',
            ]);
        }

        if ($plan->is_active !== $active) {
            $plan->forceFill(['is_active' => $active])->save();

            $this->logger->log(
                $active ? 'platform.subscription_plan_activated' : 'platform.subscription_plan_deactivated',
                $actor,
                null,
                $plan,
                ['code' => $plan->code],
            );
        }

        return $plan->refresh();
    }

    public function setDefault(SubscriptionPlan $plan, User $actor): SubscriptionPlan
    {
        if (! $plan->is_active) {
            throw ValidationException::withMessages([
                'plan' => 'Aktifkan paket terlebih dahulu sebelum menjadikannya default.',
            ]);
        }

        return DB::transaction(function () use ($plan, $actor): SubscriptionPlan {
            SubscriptionPlan::query()
                ->whereKeyNot($plan->getKey())
                ->update(['is_default' => false]);

            $plan->forceFill(['is_default' => true, 'is_active' => true])->save();

            $this->logger->log('platform.subscription_plan_default_changed', $actor, null, $plan, [
                'code' => $plan->code,
            ]);

            return $plan->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validatedAttributes(array $data, ?SubscriptionPlan $plan = null): array
    {
        $validated = Validator::make($data, [
            'code' => [
                'required',
                'string',
                'max:40',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('subscription_plans', 'code')->ignore($plan?->getKey()),
            ],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price_amount' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'currency' => ['required', 'string', 'in:IDR,USD,SGD,MYR'],
            'billing_interval' => ['required', Rule::enum(BillingInterval::class)],
            'trial_days' => ['required', 'integer', 'between:0,365'],
            'staff_limit' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'member_limit' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'program_limit' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'monthly_transaction_limit' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'features' => ['array'],
            'features.*' => [Rule::enum(PlanFeature::class)],
            'is_active' => ['boolean'],
            'is_default' => ['boolean'],
            'sort_order' => ['integer', 'between:0,999'],
        ])->validate();

        return [
            ...$validated,
            'code' => strtolower(trim((string) $validated['code'])),
            'is_active' => (bool) ($validated['is_active'] ?? false),
            'is_default' => (bool) ($validated['is_default'] ?? false),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ];
    }

    /**
     * @param  array<int, mixed>  $features
     * @return list<string>
     */
    private function normalizeFeatures(array $features): array
    {
        $valid = PlanFeature::values();

        return array_values(array_unique(array_filter(
            array_map('strval', $features),
            static fn (string $feature): bool => in_array($feature, $valid, true),
        )));
    }
}
