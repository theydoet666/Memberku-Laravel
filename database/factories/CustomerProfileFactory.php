<?php

namespace Database\Factories;

use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerProfile>
 */
class CustomerProfileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'birth_date' => fake()->optional()->date(),
            'gender' => fake()->optional()->randomElement(['male', 'female']),
            'address' => fake()->optional()->address(),
            'avatar_path' => null,
            'marketing_consent_at' => null,
            'privacy_accepted_at' => null,
        ];
    }
}
