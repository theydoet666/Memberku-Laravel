<?php

namespace Database\Factories;

use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Models\LoyaltyWallet;
use App\Models\StampLedger;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StampLedger>
 */
class StampLedgerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => fn (array $attributes): int => (int) LoyaltyWallet::query()
                ->whereKey($attributes['loyalty_wallet_id'])
                ->value('business_id'),
            'loyalty_wallet_id' => LoyaltyWallet::factory(),
            'membership_id' => fn (array $attributes): int => (int) LoyaltyWallet::query()
                ->whereKey($attributes['loyalty_wallet_id'])
                ->value('membership_id'),
            'loyalty_program_id' => fn (array $attributes): int => (int) LoyaltyWallet::query()
                ->whereKey($attributes['loyalty_wallet_id'])
                ->value('loyalty_program_id'),
            'transaction_id' => null,
            'entry_type' => LedgerEntryType::Earn->value,
            'stamps_delta' => 1,
            'balance_after' => null,
            'source_type' => null,
            'source_id' => null,
            'idempotency_key' => 'factory:'.Str::uuid()->toString(),
            'rule_snapshot' => null,
            'reason' => null,
            'expires_at' => null,
            'actor_user_id' => null,
            'posted_at' => now(),
            'created_at' => now(),
        ];
    }

    public function forWallet(LoyaltyWallet $wallet): static
    {
        return $this->state(fn (array $attributes): array => [
            'business_id' => $wallet->business_id,
            'loyalty_wallet_id' => $wallet->getKey(),
            'membership_id' => $wallet->membership_id,
            'loyalty_program_id' => $wallet->loyalty_program_id,
        ]);
    }

    public function earn(int $stamps = 1): static
    {
        return $this->state(fn (array $attributes): array => [
            'entry_type' => LedgerEntryType::Earn->value,
            'stamps_delta' => $stamps,
        ]);
    }
}
