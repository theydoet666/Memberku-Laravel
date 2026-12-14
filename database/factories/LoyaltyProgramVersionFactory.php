<?php

namespace Database\Factories;

use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoyaltyProgramVersion>
 */
class LoyaltyProgramVersionFactory extends Factory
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
            'version_number' => 1,
            'snapshot' => ['program' => [], 'rules' => []],
            'created_by' => null,
            'created_at' => now(),
        ];
    }

    public function forProgram(LoyaltyProgram $program): static
    {
        return $this->state(fn (array $attributes): array => [
            'loyalty_program_id' => $program->getKey(),
            'business_id' => $program->business_id,
        ]);
    }
}
