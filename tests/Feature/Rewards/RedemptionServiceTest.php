<?php

namespace Tests\Feature\Rewards;

use App\Domain\Loyalty\Enums\AccumulationMode;
use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Loyalty\StampWalletService;
use App\Domain\Rewards\Enums\RedemptionStatus;
use App\Domain\Rewards\RedemptionService;
use App\Models\ActivityLog;
use App\Models\Business;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyWallet;
use App\Models\Membership;
use App\Models\RewardRedemption;
use App\Models\StampLedger;
use App\Models\StampLotConsumption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class RedemptionServiceTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private function service(): RedemptionService
    {
        return app(RedemptionService::class);
    }

    private function program(Business $business, AccumulationMode $mode = AccumulationMode::DeductCost): LoyaltyProgram
    {
        return LoyaltyProgram::factory()
            ->forBusiness($business)
            ->active()
            ->create(['accumulation_mode' => $mode->value]);
    }

    private function membership(Business $business): Membership
    {
        return Membership::factory()
            ->forBusiness($business)
            ->forCustomer($this->createCustomer())
            ->create();
    }

    private function reward(LoyaltyProgram $program, array $overrides = []): LoyaltyReward
    {
        return LoyaltyReward::factory()
            ->forProgram($program)
            ->active()
            ->create(array_merge([
                'stamp_cost' => 5,
                'stock_quantity' => 10,
            ], $overrides));
    }

    private function seedStamps(
        Business $business,
        Membership $membership,
        LoyaltyProgram $program,
        int $stamps,
    ): LoyaltyWallet {
        $wallets = app(StampWalletService::class);
        $wallet = $wallets->walletFor($business, $membership, $program);

        if ($stamps > 0) {
            $wallets->post($wallet, LedgerEntryType::Earn, $stamps, [
                'idempotency_key' => 'seed:'.Str::uuid()->toString(),
                'posted_at' => now(),
            ]);
        }

        return $wallet->refresh();
    }

    /**
     * @return array{owner: User, business: Business, program: LoyaltyProgram, customer: User, membership: Membership, reward: LoyaltyReward}
     */
    private function scenario(
        AccumulationMode $mode = AccumulationMode::DeductCost,
        array $rewardOverrides = [],
        int $stamps = 12,
    ): array {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = $this->program($business, $mode);
        $customer = $this->createCustomer();
        $membership = Membership::factory()
            ->forBusiness($business)
            ->forCustomer($customer)
            ->create();
        $reward = $this->reward($program, $rewardOverrides);

        $this->seedStamps($business, $membership, $program, $stamps);

        return compact('owner', 'business', 'program', 'customer', 'membership', 'reward');
    }

    public function test_staff_redeem_deducts_cost_and_writes_one_redeem_ledger(): void
    {
        ['owner' => $owner, 'business' => $business, 'membership' => $membership, 'reward' => $reward] = $this->scenario();

        $redemption = $this->service()->staffRedeem(
            $business,
            $membership,
            $reward,
            $owner,
            'staff-redeem-1',
        );

        $this->assertSame(RedemptionStatus::Confirmed, $redemption->status);
        $this->assertSame(5, $redemption->stamps_charged);
        $this->assertSame(AccumulationMode::DeductCost, $redemption->mode_applied);
        $this->assertSame(7, (int) $redemption->wallet->fresh()->balance_stamps);
        $this->assertSame(1, (int) $reward->fresh()->redeemed_quantity);

        $this->assertSame(1, StampLedger::query()
            ->where('redemption_id', $redemption->getKey())
            ->where('entry_type', LedgerEntryType::Redeem->value)
            ->count());
    }

    public function test_reset_mode_charges_entire_cycle_balance(): void
    {
        ['owner' => $owner, 'business' => $business, 'membership' => $membership, 'reward' => $reward] = $this->scenario(
            AccumulationMode::ResetOnReward,
        );

        $redemption = $this->service()->staffRedeem($business, $membership, $reward, $owner);

        $this->assertSame(12, $redemption->stamps_charged);
        $this->assertSame(0, (int) $redemption->wallet->fresh()->balance_stamps);
        $this->assertSame(1, StampLedger::query()
            ->where('redemption_id', $redemption->getKey())
            ->where('entry_type', LedgerEntryType::Reset->value)
            ->count());
    }

    public function test_staff_redeem_rejects_insufficient_stamps(): void
    {
        ['owner' => $owner, 'business' => $business, 'membership' => $membership, 'reward' => $reward] = $this->scenario(
            stamps: 3,
        );

        try {
            $this->service()->staffRedeem($business, $membership, $reward, $owner);
            $this->fail('Expected insufficient stamps to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reward', $exception->errors());
        }

        $this->assertSame(0, RewardRedemption::query()->count());
        $this->assertSame(3, (int) $membership->loyaltyWallets()->first()->balance_stamps);
    }

    public function test_qr_request_and_confirm_charge_once(): void
    {
        ['owner' => $owner, 'business' => $business, 'customer' => $customer, 'membership' => $membership, 'reward' => $reward] = $this->scenario();

        $result = $this->service()->request(
            $business,
            $membership,
            $reward,
            $customer,
            'request-1',
        );

        $redemption = $result['redemption'];
        $rawToken = $result['raw_token'];

        $this->assertSame(RedemptionStatus::Pending, $redemption->status);
        $this->assertNotNull($rawToken);
        $this->assertSame(0, $redemption->stamps_charged);
        $this->assertSame(12, (int) $membership->loyaltyWallets()->first()->balance_stamps);
        $this->assertNotSame($rawToken, $redemption->token->token_hash);
        $this->assertSame(0, (int) $reward->fresh()->redeemed_quantity);

        $confirmed = $this->service()->confirmByToken($business, $rawToken, $owner, 'confirm-1');

        $this->assertSame(RedemptionStatus::Confirmed, $confirmed->status);
        $this->assertSame(5, $confirmed->stamps_charged);
        $this->assertSame(7, (int) $confirmed->wallet->fresh()->balance_stamps);
        $this->assertNotNull($confirmed->token->fresh()->consumed_at);
        $this->assertSame(1, (int) $reward->fresh()->redeemed_quantity);

        $again = $this->service()->confirmByToken($business, $rawToken, $owner, 'confirm-1');

        $this->assertTrue($again->is($confirmed));
        $this->assertSame(7, (int) $confirmed->wallet->fresh()->balance_stamps);
        $this->assertSame(1, StampLedger::query()
            ->where('redemption_id', $redemption->getKey())
            ->where('entry_type', LedgerEntryType::Redeem->value)
            ->count());

        $this->expectException(ValidationException::class);

        $this->service()->confirmByToken($business, $rawToken, $owner, 'confirm-2');
    }

    public function test_expired_token_is_rejected_and_command_expires_pending(): void
    {
        ['owner' => $owner, 'business' => $business, 'customer' => $customer, 'membership' => $membership, 'reward' => $reward] = $this->scenario();

        $result = $this->service()->request($business, $membership, $reward, $customer);
        $redemption = $result['redemption'];

        $redemption->token->forceFill(['expires_at' => now()->subMinute()])->save();

        try {
            $this->service()->confirmByToken($business, $result['raw_token'], $owner);
            $this->fail('Expected expired token to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('token', $exception->errors());
        }

        $this->assertSame(1, $this->service()->expirePending());
        $this->assertSame(0, $this->service()->expirePending());
        $this->assertSame(RedemptionStatus::Expired, $redemption->fresh()->status);
        $this->assertSame(12, (int) $membership->loyaltyWallets()->first()->balance_stamps);
        $this->assertSame(0, (int) $reward->fresh()->redeemed_quantity);
    }

    public function test_token_from_another_tenant_is_rejected(): void
    {
        ['business' => $business, 'customer' => $customer, 'membership' => $membership, 'reward' => $reward] = $this->scenario();

        $result = $this->service()->request($business, $membership, $reward, $customer);

        $otherOwner = $this->createCustomer();
        $otherBusiness = $this->createBusinessFor($otherOwner);

        $this->expectException(ValidationException::class);

        $this->service()->confirmByToken($otherBusiness, $result['raw_token'], $otherOwner);
    }

    public function test_stock_cannot_go_negative_under_two_confirmations(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = $this->program($business);
        $reward = $this->reward($program, ['stock_quantity' => 1]);

        $first = $this->membership($business);
        $second = $this->membership($business);
        $this->seedStamps($business, $first, $program, 10);
        $this->seedStamps($business, $second, $program, 10);

        $firstRequest = $this->service()->request($business, $first, $reward, $first->customer);
        $secondRequest = $this->service()->request($business, $second, $reward, $second->customer);

        $this->service()->confirmByToken($business, $firstRequest['raw_token'], $owner);

        try {
            $this->service()->confirmByToken($business, $secondRequest['raw_token'], $owner);
            $this->fail('Expected sold out confirmation to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reward', $exception->errors());
        }

        $this->assertSame(1, (int) $reward->fresh()->redeemed_quantity);
        $this->assertSame(0, $reward->fresh()->availableStock());
        $this->assertSame(10, (int) $second->loyaltyWallets()->first()->balance_stamps);
    }

    public function test_member_limit_is_enforced_and_released_after_cancel(): void
    {
        ['owner' => $owner, 'business' => $business, 'membership' => $membership, 'reward' => $reward] = $this->scenario(
            rewardOverrides: ['max_per_member' => 1, 'stock_quantity' => 10],
        );

        $first = $this->service()->staffRedeem($business, $membership, $reward, $owner);

        try {
            $this->service()->staffRedeem($business, $membership, $reward, $owner);
            $this->fail('Expected member limit to be enforced.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reward', $exception->errors());
        }

        $this->service()->cancel($business, $first, $owner, 'Salah pilih reward.');

        $second = $this->service()->staffRedeem($business, $membership, $reward, $owner);

        $this->assertSame(RedemptionStatus::Confirmed, $second->status);
    }

    public function test_cancel_confirmed_deduct_restores_stamps_stock_and_lots(): void
    {
        ['owner' => $owner, 'business' => $business, 'membership' => $membership, 'reward' => $reward] = $this->scenario();

        $redemption = $this->service()->staffRedeem($business, $membership, $reward, $owner);

        $this->assertSame(7, (int) $redemption->wallet->fresh()->balance_stamps);
        $this->assertSame(1, StampLotConsumption::query()
            ->whereIn('consumption_ledger_id', $redemption->ledgers()->pluck('id'))
            ->count());

        $cancelled = $this->service()->cancel(
            $business,
            $redemption,
            $owner,
            'Customer membatalkan.',
            'cancel-1',
        );

        $this->assertSame(RedemptionStatus::Cancelled, $cancelled->status);
        $this->assertSame(5, $cancelled->stamps_restored);
        $this->assertSame(12, (int) $cancelled->wallet->fresh()->balance_stamps);
        $this->assertSame(0, (int) $reward->fresh()->redeemed_quantity);
        $this->assertSame(0, (int) $cancelled->wallet->fresh()->lifetime_redeemed);
        $this->assertSame(0, StampLotConsumption::query()
            ->whereIn('consumption_ledger_id', $redemption->ledgers()->pluck('id'))
            ->count());

        $this->service()->cancel($business, $redemption->refresh(), $owner, 'Customer membatalkan.', 'cancel-2');

        $this->assertSame(12, (int) $cancelled->wallet->fresh()->balance_stamps);
    }

    public function test_cancel_reset_restores_the_full_previous_balance(): void
    {
        ['owner' => $owner, 'business' => $business, 'membership' => $membership, 'reward' => $reward] = $this->scenario(
            AccumulationMode::ResetOnReward,
        );

        $redemption = $this->service()->staffRedeem($business, $membership, $reward, $owner);
        $this->assertSame(0, (int) $redemption->wallet->fresh()->balance_stamps);

        $cancelled = $this->service()->cancel($business, $redemption, $owner, 'Reset dibatalkan.');

        $this->assertSame(12, (int) $cancelled->wallet->fresh()->balance_stamps);
        $this->assertSame(12, $cancelled->stamps_restored);
    }

    public function test_fulfilled_redemption_cannot_be_cancelled(): void
    {
        ['owner' => $owner, 'business' => $business, 'membership' => $membership, 'reward' => $reward] = $this->scenario();

        $redemption = $this->service()->staffRedeem($business, $membership, $reward, $owner);
        $fulfilled = $this->service()->fulfill($business, $redemption, $owner);

        $this->assertSame(RedemptionStatus::Fulfilled, $fulfilled->status);

        $this->expectException(ValidationException::class);

        $this->service()->cancel($business, $fulfilled, $owner, 'Terlambat.');
    }

    public function test_reissued_token_invalidates_the_previous_one(): void
    {
        ['owner' => $owner, 'business' => $business, 'customer' => $customer, 'membership' => $membership, 'reward' => $reward] = $this->scenario();

        $result = $this->service()->request($business, $membership, $reward, $customer);
        $oldToken = $result['raw_token'];

        $newToken = $this->service()->reissueToken($business, $result['redemption'], $customer);

        $this->assertNotSame($oldToken, $newToken);

        try {
            $this->service()->confirmByToken($business, $oldToken, $owner);
            $this->fail('Expected the old token to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('token', $exception->errors());
        }

        $confirmed = $this->service()->confirmByToken($business, $newToken, $owner);

        $this->assertSame(RedemptionStatus::Confirmed, $confirmed->status);
    }

    public function test_staff_redeem_is_idempotent_for_same_key(): void
    {
        ['owner' => $owner, 'business' => $business, 'membership' => $membership, 'reward' => $reward] = $this->scenario();

        $first = $this->service()->staffRedeem($business, $membership, $reward, $owner, 'same-key');
        $second = $this->service()->staffRedeem($business, $membership, $reward, $owner, 'same-key');

        $this->assertTrue($first->is($second));
        $this->assertSame(1, RewardRedemption::query()->count());
        $this->assertSame(1, StampLedger::query()
            ->where('entry_type', LedgerEntryType::Redeem->value)
            ->count());
        $this->assertSame(7, (int) $membership->loyaltyWallets()->first()->balance_stamps);
    }

    public function test_redemption_numbers_are_sequential_per_business(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = $this->program($business);
        $reward = $this->reward($program);

        $membershipA = $this->membership($business);
        $membershipB = $this->membership($business);
        $this->seedStamps($business, $membershipA, $program, 10);
        $this->seedStamps($business, $membershipB, $program, 10);

        $first = $this->service()->staffRedeem($business, $membershipA, $reward, $owner);
        $second = $this->service()->staffRedeem($business, $membershipB, $reward, $owner);

        $otherOwner = $this->createCustomer();
        $otherBusiness = $this->createBusinessFor($otherOwner);
        $otherProgram = $this->program($otherBusiness);
        $otherReward = $this->reward($otherProgram);
        $otherMembership = $this->membership($otherBusiness);
        $this->seedStamps($otherBusiness, $otherMembership, $otherProgram, 10);
        $other = $this->service()->staffRedeem($otherBusiness, $otherMembership, $otherReward, $otherOwner);

        $this->assertSame('RDM-000001', $first->redemption_number);
        $this->assertSame('RDM-000002', $second->redemption_number);
        $this->assertSame('RDM-000001', $other->redemption_number);
    }

    public function test_raw_token_never_appears_in_audit_metadata(): void
    {
        ['business' => $business, 'customer' => $customer, 'membership' => $membership, 'reward' => $reward] = $this->scenario();

        $result = $this->service()->request($business, $membership, $reward, $customer);

        $log = ActivityLog::query()
            ->where('action', 'redemption.requested')
            ->latest('id')
            ->firstOrFail();

        $this->assertStringNotContainsString($result['raw_token'], json_encode($log->metadata));
        $this->assertStringContainsString($result['redemption']->redemption_number, json_encode($log->metadata));
    }

    public function test_inactive_reward_is_not_redeemable(): void
    {
        ['owner' => $owner, 'business' => $business, 'membership' => $membership, 'reward' => $reward] = $this->scenario(
            rewardOverrides: ['status' => 'inactive'],
        );

        $this->expectException(ValidationException::class);

        $this->service()->staffRedeem($business, $membership, $reward, $owner);
    }

    public function test_eligibility_reports_reasons(): void
    {
        ['business' => $business, 'membership' => $membership, 'reward' => $reward] = $this->scenario(stamps: 2);

        $eligibility = $this->service()->eligibility($business, $membership, $reward);

        $this->assertFalse($eligibility['eligible']);
        $this->assertSame(2, $eligibility['balance']);
        $this->assertSame(5, $eligibility['stamp_cost']);
        $this->assertNotEmpty($eligibility['reasons']);
    }
}
