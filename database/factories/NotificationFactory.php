<?php

namespace Database\Factories;

use App\Domain\Notifications\Enums\NotificationType;
use App\Models\Business;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notification>
 */
class NotificationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'business_id' => null,
            'type' => $this->faker->randomElement(NotificationType::cases())->value,
            'title' => $this->faker->sentence(4),
            'body' => $this->faker->sentence(),
            'data' => null,
            'read_at' => null,
        ];
    }

    public function forBusiness(?Business $business): static
    {
        return $this->state(fn (array $attributes): array => [
            'business_id' => $business?->getKey(),
        ]);
    }

    public function read(): static
    {
        return $this->state(fn (array $attributes): array => [
            'read_at' => now(),
        ]);
    }
}
