<?php

namespace Database\Factories;

use App\Domain\Loyalty\Enums\RoundingMode;
use App\Domain\Loyalty\Enums\RuleType;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyStampRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoyaltyStampRule>
 */
class LoyaltyStampRuleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'loyalty_program_id' => LoyaltyProgram::factory(),
            'business_id' => fn (array $attributes): int => (int) LoyaltyProgram::query()
                ->whereKey($attributes['loyalty_program_id'])
                ->value('business_id'),
            'name' => 'Stamp per transaksi',
            'rule_type' => RuleType::PerTransaction->value,
            'priority' => 100,
            'is_active' => true,
            'minimum_amount' => null,
            'amount_step' => null,
            'stamps_per_step' => null,
            'stamps_per_transaction' => 1,
            'max_stamps_per_transaction' => null,
            'rounding' => RoundingMode::Floor->value,
            'item_rule_json' => null,
            'valid_from' => null,
            'valid_until' => null,
            'version' => 1,
        ];
    }

    public function forProgram(LoyaltyProgram $program): static
    {
        return $this->state(fn (array $attributes): array => [
            'loyalty_program_id' => $program->getKey(),
            'business_id' => $program->business_id,
        ]);
    }

    public function amountThreshold(string $step = '50000', int $stampsPerStep = 1): static
    {
        return $this->state(fn (array $attributes): array => [
            'name' => 'Stamp per kelipatan nominal',
            'rule_type' => RuleType::AmountThreshold->value,
            'amount_step' => $step,
            'stamps_per_step' => $stampsPerStep,
            'stamps_per_transaction' => null,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $items
     */
    public function itemBased(?array $items = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'name' => 'Stamp produk tertentu',
            'rule_type' => RuleType::ItemBased->value,
            'stamps_per_transaction' => null,
            'item_rule_json' => [
                'items' => $items ?? [
                    ['code' => 'KOPI', 'name' => 'Kopi', 'stamps' => 1, 'basis' => 'line'],
                ],
            ],
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
