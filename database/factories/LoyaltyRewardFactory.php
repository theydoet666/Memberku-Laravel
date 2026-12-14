<?php

namespace Database\Factories;

use App\Domain\Loyalty\Enums\AccumulationMode;
use App\Domain\Rewards\Enums\RewardStatus;
use App\Models\Business;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoyaltyReward>
 */
class LoyaltyRewardFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'loyalty_program_id' => function (array $attributes): int {
                return (int) LoyaltyProgram::factory()
                    ->forBusiness(Business::query()->findOrFail($attributes['business_id']))
                    ->active()
                    ->create()
                    ->getKey();
            },
            'name' => fake()->unique()->words(3, true),
            'description' => fake()->optional()->sentence(),
            'image_path' => null,
            'stamp_cost' => 5,
            'stock_quantity' => null,
            'redeemed_quantity' => 0,
            'max_per_member' => null,
            'active_from' => null,
            'active_until' => null,
            'redemption_mode' => null,
            'status' => RewardStatus::Draft->value,
            'terms' => null,
            'sort_order' => 0,
        ];
    }

    public function forBusiness(Business $business): static
    {
        return $this->state(fn (array $attributes): array => [
            'business_id' => $business->getKey(),
        ]);
    }

    public function forProgram(LoyaltyProgram $program): static
    {
        return $this->state(fn (array $attributes): array => [
            'business_id' => $program->business_id,
            'loyalty_program_id' => $program->getKey(),
        ]);
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => RewardStatus::Active->value,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => RewardStatus::Inactive->value,
        ]);
    }

    public function ended(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => RewardStatus::Ended->value,
        ]);
    }

    public function deductMode(): static
    {
        return $this->state(fn (array $attributes): array => [
            'redemption_mode' => AccumulationMode::DeductCost->value,
        ]);
    }

    public function resetMode(): static
    {
        return $this->state(fn (array $attributes): array => [
            'redemption_mode' => AccumulationMode::ResetOnReward->value,
        ]);
    }

    public function withStock(int $stock, int $redeemed = 0): static
    {
        return $this->state(fn (array $attributes): array => [
            'stock_quantity' => $stock,
            'redeemed_quantity' => $redeemed,
        ]);
    }
}
