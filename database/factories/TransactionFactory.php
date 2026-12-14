<?php

namespace Database\Factories;

use App\Domain\Transactions\Enums\TransactionStatus;
use App\Models\Business;
use App\Models\Membership;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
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
            'transaction_number' => 'TRX-'.Str::upper(Str::random(8)),
            'idempotency_key' => null,
            'subtotal' => '100000.00',
            'discount_amount' => '0.00',
            'tax_amount' => '0.00',
            'total_amount' => '100000.00',
            'refunded_amount' => '0.00',
            'currency' => 'IDR',
            'status' => TransactionStatus::Draft->value,
            'occurred_at' => now(),
            'completed_at' => null,
            'recorded_by' => User::factory(),
            'rule_snapshot' => null,
            'reversed_stamps' => 0,
            'notes' => null,
        ];
    }

    public function forBusiness(Business $business): static
    {
        return $this->state(fn (array $attributes): array => [
            'business_id' => $business->getKey(),
        ]);
    }

    public function forMembership(Membership $membership): static
    {
        return $this->state(fn (array $attributes): array => [
            'business_id' => $membership->business_id,
            'membership_id' => $membership->getKey(),
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TransactionStatus::Completed->value,
            'completed_at' => now(),
        ]);
    }

    public function voided(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TransactionStatus::Voided->value,
            'completed_at' => now(),
        ]);
    }
}
