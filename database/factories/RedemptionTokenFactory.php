<?php

namespace Database\Factories;

use App\Models\RedemptionToken;
use App\Models\RewardRedemption;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RedemptionToken>
 */
class RedemptionTokenFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => fn (array $attributes): int => (int) RewardRedemption::query()
                ->whereKey($attributes['reward_redemption_id'])
                ->value('business_id'),
            'reward_redemption_id' => RewardRedemption::factory(),
            'token_hash' => RedemptionToken::hashToken(Str::random(43)),
            'expires_at' => now()->addMinutes(2),
            'consumed_at' => null,
            'created_at' => now(),
        ];
    }

    public function forRedemption(RewardRedemption $redemption): static
    {
        return $this->state(fn (array $attributes): array => [
            'business_id' => $redemption->business_id,
            'reward_redemption_id' => $redemption->getKey(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'expires_at' => now()->subMinutes(3),
        ]);
    }

    public function consumed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'consumed_at' => now(),
        ]);
    }
}
