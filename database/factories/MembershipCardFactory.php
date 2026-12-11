<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Membership;
use App\Models\MembershipCard;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MembershipCard>
 */
class MembershipCardFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = Str::random(43);

        return [
            'business_id' => Business::factory(),
            'membership_id' => Membership::factory(),
            'public_code' => $code,
            'public_code_hash' => hash('sha256', $code),
            'issued_at' => now(),
            'revoked_at' => null,
        ];
    }

    public function forMembership(Membership $membership): static
    {
        $code = Str::random(43);

        return $this->state(fn (array $attributes) => [
            'business_id' => $membership->business_id,
            'membership_id' => $membership->getKey(),
            'public_code' => $code,
            'public_code_hash' => hash('sha256', $code),
        ]);
    }
}
