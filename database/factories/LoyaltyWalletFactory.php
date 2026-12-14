<?php

namespace Database\Factories;

use App\Domain\Loyalty\Enums\WalletStatus;
use App\Models\Business;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyWallet;
use App\Models\Membership;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoyaltyWallet>
 */
class LoyaltyWalletFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'membership_id' => function (array $attributes): int {
                return (int) Membership::factory()
                    ->forBusiness(Business::query()->findOrFail($attributes['business_id']))
                    ->create()
                    ->getKey();
            },
            'loyalty_program_id' => function (array $attributes): int {
                return (int) LoyaltyProgram::factory()
                    ->forBusiness(Business::query()->findOrFail($attributes['business_id']))
                    ->create()
                    ->getKey();
            },
            'cycle_number' => 1,
            'balance_stamps' => 0,
            'lifetime_earned' => 0,
            'lifetime_redeemed' => 0,
            'status' => WalletStatus::Active->value,
        ];
    }

    public function forMembership(Membership $membership): static
    {
        return $this->state(fn (array $attributes): array => [
            'business_id' => $membership->business_id,
            'membership_id' => $membership->getKey(),
        ]);
    }

    public function forProgram(LoyaltyProgram $program): static
    {
        return $this->state(fn (array $attributes): array => [
            'business_id' => $program->business_id,
            'loyalty_program_id' => $program->getKey(),
        ]);
    }

    public function withBalance(int $balance): static
    {
        return $this->state(fn (array $attributes): array => [
            'balance_stamps' => $balance,
            'lifetime_earned' => max(0, $balance),
        ]);
    }
}
