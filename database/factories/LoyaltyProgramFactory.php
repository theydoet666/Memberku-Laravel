<?php

namespace Database\Factories;

use App\Domain\Loyalty\Enums\AccumulationMode;
use App\Domain\Loyalty\Enums\ExpiryMode;
use App\Domain\Loyalty\Enums\ProgramStatus;
use App\Domain\Loyalty\Enums\StackingMode;
use App\Models\Business;
use App\Models\LoyaltyProgram;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoyaltyProgram>
 */
class LoyaltyProgramFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'name' => fake()->unique()->words(3, true).' rewards',
            'description' => fake()->optional()->sentence(),
            'status' => ProgramStatus::Draft->value,
            'starts_at' => null,
            'ends_at' => null,
            'timezone' => 'Asia/Jakarta',
            'accumulation_mode' => AccumulationMode::DeductCost->value,
            'expiry_mode' => ExpiryMode::Never->value,
            'expiry_days' => null,
            'expiry_at' => null,
            'stacking_mode' => StackingMode::HighestOnly->value,
            'priority' => 100,
            'minimum_transaction_amount' => null,
            'max_stamps_per_transaction' => null,
            'current_version' => 1,
            'created_by' => null,
        ];
    }

    public function forBusiness(Business $business): static
    {
        return $this->state(fn (array $attributes): array => [
            'business_id' => $business->getKey(),
        ]);
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => ProgramStatus::Active->value,
        ]);
    }

    public function paused(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => ProgramStatus::Paused->value,
        ]);
    }

    public function ended(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => ProgramStatus::Ended->value,
        ]);
    }
}
