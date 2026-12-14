<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\IdempotencyKey;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<IdempotencyKey>
 */
class IdempotencyKeyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'user_id' => null,
            'scope' => 'transaction.create',
            'idempotency_key' => Str::uuid()->toString(),
            'request_hash' => hash('sha256', ''),
            'resource_type' => null,
            'resource_id' => null,
            'response_code' => null,
            'response_body' => null,
            'expires_at' => now()->addDay(),
            'created_at' => now(),
        ];
    }
}
