<?php

namespace Database\Factories;

use App\Domain\Membership\Enums\MembershipSource;
use App\Domain\Membership\Enums\MembershipStatus;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Membership>
 */
class MembershipFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'customer_id' => User::factory(),
            'member_number' => 'MBR-'.Str::upper(Str::random(8)),
            'status' => MembershipStatus::Active->value,
            'source' => MembershipSource::SelfSignup->value,
            'joined_at' => now(),
            'expires_at' => null,
            'created_by' => null,
            'notes' => null,
        ];
    }

    public function forBusiness(Business $business): static
    {
        return $this->state(fn (array $attributes) => [
            'business_id' => $business->getKey(),
        ]);
    }

    public function forCustomer(User $customer): static
    {
        return $this->state(fn (array $attributes) => [
            'customer_id' => $customer->getKey(),
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => MembershipStatus::Pending->value,
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => MembershipStatus::Suspended->value,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => MembershipStatus::Expired->value,
            'expires_at' => now()->subDay(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => MembershipStatus::Cancelled->value,
        ]);
    }
}
