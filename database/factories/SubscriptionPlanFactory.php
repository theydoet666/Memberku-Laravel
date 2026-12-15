<?php

namespace Database\Factories;

use App\Domain\Platform\Enums\BillingInterval;
use App\Domain\Platform\Enums\PlanFeature;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SubscriptionPlan>
 */
class SubscriptionPlanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = 'plan-'.Str::lower(Str::random(6));

        return [
            'code' => $code,
            'name' => 'Paket '.Str::upper(Str::random(4)),
            'description' => fake()->optional()->sentence(),
            'price_amount' => 0,
            'currency' => 'IDR',
            'billing_interval' => BillingInterval::Monthly->value,
            'trial_days' => 14,
            'staff_limit' => null,
            'member_limit' => null,
            'program_limit' => null,
            'monthly_transaction_limit' => null,
            'features' => PlanFeature::values(),
            'is_active' => true,
            'is_default' => false,
            'sort_order' => 0,
        ];
    }

    public function default(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    /**
     * @param  array<string, int|null>  $limits
     */
    public function withLimits(array $limits): static
    {
        return $this->state(fn (array $attributes): array => [
            'staff_limit' => $limits['staff'] ?? null,
            'member_limit' => $limits['member'] ?? null,
            'program_limit' => $limits['program'] ?? null,
            'monthly_transaction_limit' => $limits['transaction'] ?? null,
        ]);
    }
}
