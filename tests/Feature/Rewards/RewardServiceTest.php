<?php

namespace Tests\Feature\Rewards;

use App\Domain\Loyalty\Enums\ProgramStatus;
use App\Domain\Rewards\Enums\RewardStatus;
use App\Domain\Rewards\RewardService;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Models\LoyaltyProgram;
use App\Models\Membership;
use App\Models\RewardRedemption;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class RewardServiceTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private function service(): RewardService
    {
        return app(RewardService::class);
    }

    private function activeProgram($business): LoyaltyProgram
    {
        return LoyaltyProgram::factory()->forBusiness($business)->active()->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function data(LoyaltyProgram $program, array $overrides = []): array
    {
        return array_merge([
            'loyalty_program_id' => $program->getKey(),
            'name' => 'Kopi gratis',
            'description' => 'Satu gelas kopi ukuran reguler.',
            'stamp_cost' => 5,
            'stock_quantity' => 10,
            'max_per_member' => 2,
            'sort_order' => 1,
        ], $overrides);
    }

    public function test_owner_can_create_a_draft_reward(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = $this->activeProgram($business);

        $reward = $this->service()->create($business, $this->data($program), $owner);

        $this->assertSame(RewardStatus::Draft, $reward->status);
        $this->assertSame($program->getKey(), $reward->loyalty_program_id);
        $this->assertSame(5, $reward->stamp_cost);
        $this->assertSame(10, $reward->stock_quantity);
        $this->assertSame(0, $reward->redeemed_quantity);
    }

    public function test_reward_can_be_activated_only_when_program_is_active(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = LoyaltyProgram::factory()->forBusiness($business)->create(['status' => ProgramStatus::Draft->value]);
        $reward = $this->service()->create($business, $this->data($program), $owner);

        $this->expectException(ValidationException::class);

        $this->service()->changeStatus($business, $reward, RewardStatus::Active, $owner);
    }

    public function test_activation_rejects_expired_period_and_sold_out_stock(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = $this->activeProgram($business);

        $expired = $this->service()->create($business, $this->data($program, [
            'active_until' => now()->subDay()->toIso8601String(),
        ]), $owner);

        try {
            $this->service()->changeStatus($business, $expired, RewardStatus::Active, $owner);
            $this->fail('Expected expired reward activation to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $soldOut = $this->service()->create($business, $this->data($program, [
            'stock_quantity' => 2,
        ]), $owner);
        $soldOut->forceFill(['redeemed_quantity' => 2])->save();

        $this->expectException(ValidationException::class);

        $this->service()->changeStatus($business, $soldOut->refresh(), RewardStatus::Active, $owner);
    }

    public function test_update_cannot_reduce_stock_below_redeemed_quantity(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = $this->activeProgram($business);
        $reward = $this->service()->create($business, $this->data($program), $owner);
        $reward->forceFill(['redeemed_quantity' => 4])->save();

        $this->expectException(ValidationException::class);

        $this->service()->update($business, $reward->refresh(), $this->data($program, [
            'stock_quantity' => 3,
        ]), $owner);
    }

    public function test_update_changes_reward_fields_and_mode_override(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = $this->activeProgram($business);
        $reward = $this->service()->create($business, $this->data($program), $owner);

        $updated = $this->service()->update($business, $reward, $this->data($program, [
            'name' => 'Kopi besar',
            'stamp_cost' => 8,
            'redemption_mode' => 'reset_on_reward',
            'terms' => 'Tunjukkan QR ke kasir.',
        ]), $owner);

        $this->assertSame('Kopi besar', $updated->name);
        $this->assertSame(8, $updated->stamp_cost);
        $this->assertSame('reset_on_reward', $updated->redemption_mode->value);
        $this->assertSame('Tunjukkan QR ke kasir.', $updated->terms);
    }

    public function test_end_reward_is_terminal(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = $this->activeProgram($business);
        $reward = $this->service()->create($business, $this->data($program), $owner);

        $this->service()->changeStatus($business, $reward, RewardStatus::Active, $owner);
        $ended = $this->service()->changeStatus($business, $reward->refresh(), RewardStatus::Ended, $owner);

        $this->assertSame(RewardStatus::Ended, $ended->status);

        $this->expectException(ValidationException::class);

        $this->service()->changeStatus($business, $ended, RewardStatus::Active, $owner);
    }

    public function test_only_draft_rewards_without_redemptions_can_be_deleted(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = $this->activeProgram($business);

        $draft = $this->service()->create($business, $this->data($program), $owner);
        $this->service()->delete($business, $draft, $owner);
        $this->assertModelMissing($draft);

        $active = $this->service()->create($business, $this->data($program, ['name' => 'Reward aktif']), $owner);
        $this->service()->changeStatus($business, $active, RewardStatus::Active, $owner);

        try {
            $this->service()->delete($business, $active->refresh(), $owner);
            $this->fail('Expected active reward deletion to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reward', $exception->errors());
        }

        $used = $this->service()->create($business, $this->data($program, ['name' => 'Reward terpakai']), $owner);
        RewardRedemption::factory()->forReward($used, Membership::factory()->forBusiness($business)->create())->create();

        $this->expectException(ValidationException::class);

        $this->service()->delete($business, $used, $owner);
    }

    public function test_staff_cannot_manage_rewards(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = $this->activeProgram($business);
        $staff = $this->createCustomer();
        $this->addMember($business, $staff, BusinessRole::Staff);

        $this->expectException(AuthorizationException::class);

        $this->service()->create($business, $this->data($program), $staff);
    }

    public function test_reward_belongs_to_tenant(): void
    {
        $ownerA = $this->createCustomer();
        $businessA = $this->createBusinessFor($ownerA);
        $programA = $this->activeProgram($businessA);
        $rewardA = $this->service()->create($businessA, $this->data($programA), $ownerA);

        $ownerB = $this->createCustomer();
        $businessB = $this->createBusinessFor($ownerB);

        $this->expectException(ValidationException::class);

        $this->service()->update($businessB, $rewardA, $this->data($programA, ['name' => 'Bocor']), $ownerB);
    }

    public function test_program_from_other_business_is_rejected(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $otherBusiness = $this->createBusiness();
        $foreignProgram = $this->activeProgram($otherBusiness);

        $this->expectException(ValidationException::class);

        $this->service()->create($business, $this->data($foreignProgram), $owner);
    }
}
