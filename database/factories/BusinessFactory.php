<?php

namespace Database\Factories;

use App\Domain\Tenant\Enums\BusinessStatus;
use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Business>
 */
class BusinessFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'category' => fake()->randomElement([
                'coffee_shop',
                'barbershop',
                'salon',
                'laundry',
                'restaurant',
                'retail',
                'workshop',
                'service',
            ]),
            'description' => fake()->optional()->sentence(),
            'logo_path' => null,
            'email' => fake()->optional()->companyEmail(),
            'phone' => fake()->optional()->phoneNumber(),
            'address' => fake()->optional()->address(),
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'status' => BusinessStatus::Active->value,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => BusinessStatus::Pending->value,
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => BusinessStatus::Suspended->value,
        ]);
    }
}
