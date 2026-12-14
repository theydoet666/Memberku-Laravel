<?php

namespace Database\Factories;

use App\Domain\Transactions\Enums\TransactionItemType;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TransactionItem>
 */
class TransactionItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => fn (array $attributes): int => (int) Transaction::query()
                ->whereKey($attributes['transaction_id'])
                ->value('business_id'),
            'transaction_id' => Transaction::factory(),
            'item_code' => Str::upper(Str::random(6)),
            'item_name' => fake()->words(2, true),
            'item_type' => TransactionItemType::Product->value,
            'quantity' => '1.000',
            'unit_price' => '50000.00',
            'line_total' => '50000.00',
            'metadata' => null,
        ];
    }

    public function forTransaction(Transaction $transaction): static
    {
        return $this->state(fn (array $attributes): array => [
            'business_id' => $transaction->business_id,
            'transaction_id' => $transaction->getKey(),
        ]);
    }
}
