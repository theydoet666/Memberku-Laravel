<?php

namespace Database\Factories;

use App\Domain\Loyalty\Enums\AccumulationMode;
use App\Domain\Rewards\Enums\RedemptionStatus;
use App\Models\Business;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyWallet;
use App\Models\Membership;
use App\Models\RewardRedemption;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RewardRedemption>
 */
class RewardRedemptionFactory extends Factory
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
                    ->active()
                    ->create()
                    ->getKey();
            },
            'loyalty_reward_id' => function (array $attributes): int {
                return (int) LoyaltyReward::factory()
                    ->forBusiness(Business::query()->findOrFail($attributes['business_id']))
                    ->forProgram(LoyaltyProgram::query()->findOrFail($attributes['loyalty_program_id']))
                    ->active()
                    ->create()
                    ->getKey();
            },
            'loyalty_wallet_id' => function (array $attributes): int {
                return (int) LoyaltyWallet::factory()->create([
                    'business_id' => $attributes['business_id'],
                    'membership_id' => $attributes['membership_id'],
                    'loyalty_program_id' => $attributes['loyalty_program_id'],
                ])->getKey();
            },
            'redemption_number' => 'RDM-'.Str::upper(Str::random(8)),
            'stamps_charged' => 0,
            'stamps_restored' => 0,
            'mode_applied' => AccumulationMode::DeductCost->value,
            'status' => RedemptionStatus::Pending->value,
            'requested_at' => now(),
            'confirmed_at' => null,
            'fulfilled_at' => null,
            'cancelled_at' => null,
            'expired_at' => null,
            'requested_by_user_id' => null,
            'confirmed_by_user_id' => null,
            'fulfilled_by_user_id' => null,
            'idempotency_key' => null,
            'cancel_reason' => null,
            'notes' => null,
        ];
    }

    public function forReward(LoyaltyReward $reward, Membership $membership): static
    {
        return $this->state(fn (array $attributes): array => [
            'business_id' => $reward->business_id,
            'membership_id' => $membership->getKey(),
            'loyalty_program_id' => $reward->loyalty_program_id,
            'loyalty_reward_id' => $reward->getKey(),
            'loyalty_wallet_id' => function (array $attributes): int {
                return (int) LoyaltyWallet::factory()->create([
                    'business_id' => $attributes['business_id'],
                    'membership_id' => $attributes['membership_id'],
                    'loyalty_program_id' => $attributes['loyalty_program_id'],
                ])->getKey();
            },
            'mode_applied' => $reward->effectiveMode()->value,
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => RedemptionStatus::Pending->value,
            'stamps_charged' => 0,
            'confirmed_at' => null,
        ]);
    }

    public function confirmed(int $stamps = 5): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => RedemptionStatus::Confirmed->value,
            'stamps_charged' => $stamps,
            'confirmed_at' => now(),
        ]);
    }

    public function fulfilled(int $stamps = 5): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => RedemptionStatus::Fulfilled->value,
            'stamps_charged' => $stamps,
            'confirmed_at' => now(),
            'fulfilled_at' => now(),
        ]);
    }
}
