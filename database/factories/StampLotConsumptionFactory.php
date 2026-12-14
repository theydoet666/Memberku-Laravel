<?php

namespace Database\Factories;

use App\Models\StampLedger;
use App\Models\StampLotConsumption;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StampLotConsumption>
 */
class StampLotConsumptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => fn (array $attributes): int => (int) StampLedger::query()
                ->whereKey($attributes['earn_ledger_id'])
                ->value('business_id'),
            'loyalty_wallet_id' => fn (array $attributes): int => (int) StampLedger::query()
                ->whereKey($attributes['earn_ledger_id'])
                ->value('loyalty_wallet_id'),
            'earn_ledger_id' => StampLedger::factory(),
            'consumption_ledger_id' => StampLedger::factory(),
            'consumed_stamps' => 1,
            'consumed_at' => now(),
        ];
    }
}
