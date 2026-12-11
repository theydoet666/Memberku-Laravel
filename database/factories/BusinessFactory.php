<?php

namespace Database\Factories;

use App\Domain\Tenant\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\BusinessCategory;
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
            'business_category_id' => BusinessCategory::factory(),
            'description' => fake()->optional()->sentence(),
            'logo_path' => null,
            'brand_color' => '#18181b',
            'email' => fake()->optional()->companyEmail(),
            'phone' => fake()->optional()->phoneNumber(),
            'address' => fake()->optional()->address(),
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'member_number_prefix' => 'MBR',
            'member_number_padding' => 5,
            'member_number_format' => '{prefix}-{number}',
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

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => BusinessStatus::Archived->value,
        ]);
    }
}
