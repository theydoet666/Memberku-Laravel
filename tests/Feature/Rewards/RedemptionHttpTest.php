<?php

namespace Tests\Feature\Rewards;

use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Loyalty\StampWalletService;
use App\Domain\Rewards\Enums\RedemptionStatus;
use App\Domain\Rewards\Enums\RewardStatus;
use App\Domain\Rewards\RedemptionService;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Models\Business;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\Membership;
use App\Models\RewardRedemption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class RedemptionHttpTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private function contextFor(Business $business, User $user): BusinessContext
    {
        return new BusinessContext(
            $business,
            $business->businessUsers()->where('user_id', $user->getKey())->firstOrFail(),
        );
    }

    private function setupBusiness(): array
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);
        $program = LoyaltyProgram::factory()->forBusiness($business)->active()->create();
        $reward = LoyaltyReward::factory()
            ->forProgram($program)
            ->active()
            ->create(['stamp_cost' => 5, 'stock_quantity' => 10]);

        $customer = $this->createCustomer();
        $membership = Membership::factory()
            ->forBusiness($business)
            ->forCustomer($customer)
            ->create();

        $wallet = app(StampWalletService::class)->walletFor($business, $membership, $program);
        app(StampWalletService::class)->post($wallet, LedgerEntryType::Earn, 12, [
            'idempotency_key' => 'seed:'.Str::uuid()->toString(),
        ]);

        return compact('owner', 'business', 'program', 'reward', 'customer', 'membership');
    }

    public function test_guests_are_redirected_from_rewards(): void
    {
        $business = $this->createBusiness();

        $this->get(route('business.rewards.index', $business))
            ->assertRedirect(route('login'));
    }

    public function test_customer_without_staff_role_cannot_open_rewards(): void
    {
        $business = $this->createBusiness();
        $customer = $this->createCustomer();

        $this->actingAs($customer)
            ->get(route('business.rewards.index', $business))
            ->assertForbidden();

        $this->actingAs($customer)
            ->get(route('business.redemptions.index', $business))
            ->assertForbidden();
    }

    public function test_staff_sees_catalog_without_management_form(): void
    {
        ['business' => $business, 'reward' => $reward] = $this->setupBusiness();
        $staff = $this->createCustomer();
        $this->addMember($business, $staff, BusinessRole::Staff);

        $this->actingAs($staff)
            ->get(route('business.rewards.index', $business))
            ->assertOk()
            ->assertSee($reward->name)
            ->assertDontSee('Reward baru');

        $this->actingAs($staff)
            ->get(route('business.rewards.show', [$business, $reward]))
            ->assertOk()
            ->assertSee('Tukar untuk member');
    }

    public function test_owner_creates_a_reward_from_the_catalog_page(): void
    {
        ['owner' => $owner, 'business' => $business, 'program' => $program] = $this->setupBusiness();

        $this->actingAs($owner);

        Volt::test('rewards.index', [
            'business' => $business,
            'context' => $this->contextFor($business, $owner),
        ])
            ->set('loyalty_program_id', (string) $program->getKey())
            ->set('name', 'Diskon 10%')
            ->set('stamp_cost', '8')
            ->set('stock_quantity', '5')
            ->set('max_per_member', '1')
            ->call('createReward')
            ->assertHasNoErrors();

        $reward = LoyaltyReward::query()->where('name', 'Diskon 10%')->firstOrFail();

        $this->assertSame(RewardStatus::Draft, $reward->status);
        $this->assertSame(8, $reward->stamp_cost);
        $this->assertSame(5, $reward->stock_quantity);
    }

    public function test_owner_activates_a_reward_from_the_detail_page(): void
    {
        ['owner' => $owner, 'business' => $business, 'program' => $program] = $this->setupBusiness();

        $reward = LoyaltyReward::factory()
            ->forProgram($program)
            ->create(['name' => 'Draf reward']);

        $this->actingAs($owner);

        Volt::test('rewards.show', [
            'business' => $business,
            'reward' => $reward,
            'context' => $this->contextFor($business, $owner),
        ])
            ->call('changeStatus', RewardStatus::Active->value)
            ->assertHasNoErrors();

        $this->assertSame(RewardStatus::Active, $reward->fresh()->status);
    }

    public function test_staff_redeems_for_a_member_and_is_redirected_to_detail(): void
    {
        ['business' => $business, 'reward' => $reward, 'membership' => $membership] = $this->setupBusiness();
        $staff = $this->createCustomer();
        $this->addMember($business, $staff, BusinessRole::Staff);

        $this->actingAs($staff);

        Volt::test('rewards.show', [
            'business' => $business,
            'reward' => $reward,
            'context' => $this->contextFor($business, $staff),
        ])
            ->set('membershipId', (string) $membership->getKey())
            ->call('redeemNow')
            ->assertHasNoErrors();

        $redemption = RewardRedemption::query()->latest('id')->firstOrFail();

        $this->assertSame(RedemptionStatus::Confirmed, $redemption->status);
        $this->assertSame(5, $redemption->stamps_charged);
        $this->assertSame(7, (int) $membership->loyaltyWallets()->first()->balance_stamps);
    }

    public function test_staff_confirms_a_customer_qr_token_from_the_redemption_index(): void
    {
        ['business' => $business, 'reward' => $reward, 'customer' => $customer, 'membership' => $membership] = $this->setupBusiness();
        $staff = $this->createCustomer();
        $this->addMember($business, $staff, BusinessRole::Staff);

        $result = app(RedemptionService::class)->request(
            $business,
            $membership,
            $reward,
            $customer,
        );

        $this->actingAs($staff);

        Volt::test('redemptions.index', [
            'business' => $business,
            'context' => $this->contextFor($business, $staff),
        ])
            ->set('token', $result['raw_token'])
            ->call('confirm')
            ->assertHasNoErrors();

        $redemption = $result['redemption']->fresh();

        $this->assertSame(RedemptionStatus::Confirmed, $redemption->status);
        $this->assertSame(5, $redemption->stamps_charged);
        $this->assertSame(7, (int) $membership->loyaltyWallets()->first()->balance_stamps);
    }

    public function test_staff_cannot_view_rewards_from_another_business(): void
    {
        ['reward' => $reward] = $this->setupBusiness();

        $otherOwner = $this->createCustomer();
        $otherBusiness = $this->createBusinessFor($otherOwner);

        $this->actingAs($otherOwner)
            ->get(route('business.rewards.show', [$otherBusiness, $reward]))
            ->assertNotFound();
    }

    public function test_member_cannot_open_rewards_of_another_membership(): void
    {
        ['membership' => $membership] = $this->setupBusiness();
        $intruder = $this->createCustomer();

        $this->actingAs($intruder)
            ->get(route('membership.rewards', $membership))
            ->assertNotFound();
    }

    public function test_customer_requests_redemption_and_sees_the_qr_code(): void
    {
        ['business' => $business, 'reward' => $reward, 'customer' => $customer, 'membership' => $membership] = $this->setupBusiness();

        $this->actingAs($customer);

        $component = Volt::test('membership.rewards', ['membership' => $membership]);

        $component->call('requestRedemption', $reward->getKey())
            ->assertHasNoErrors();

        $rawToken = $component->get('rawToken');

        $this->assertNotSame('', $rawToken);
        $this->assertSame($reward->getKey(), RewardRedemption::query()->latest('id')->firstOrFail()->loyalty_reward_id);
        $this->assertSame(12, (int) $membership->loyaltyWallets()->first()->balance_stamps);
        $this->assertSame(0, (int) $reward->fresh()->redeemed_quantity);
        $this->assertSame(1, RewardRedemption::query()->where('status', RedemptionStatus::Pending->value)->count());
    }

    public function test_customer_can_reissue_a_pending_token(): void
    {
        ['business' => $business, 'reward' => $reward, 'customer' => $customer, 'membership' => $membership] = $this->setupBusiness();

        $result = app(RedemptionService::class)->request(
            $business,
            $membership,
            $reward,
            $customer,
        );

        $this->actingAs($customer);

        $component = Volt::test('membership.rewards', ['membership' => $membership]);

        $component->call('reissueToken', $result['redemption']->getKey())
            ->assertHasNoErrors();

        $newToken = $component->get('rawToken');

        $this->assertNotSame($result['raw_token'], $newToken);
        $this->assertSame($result['redemption']->getKey(), $component->get('activeRedemptionId'));
    }

    public function test_owner_fulfills_a_confirmed_redemption(): void
    {
        ['owner' => $owner, 'business' => $business, 'reward' => $reward, 'membership' => $membership] = $this->setupBusiness();

        $redemption = app(RedemptionService::class)->staffRedeem(
            $business,
            $membership,
            $reward,
            $owner,
        );

        $this->actingAs($owner);

        Volt::test('redemptions.show', [
            'business' => $business,
            'redemption' => $redemption,
            'context' => $this->contextFor($business, $owner),
        ])
            ->call('fulfill')
            ->assertHasNoErrors();

        $this->assertSame(RedemptionStatus::Fulfilled, $redemption->fresh()->status);
    }

    public function test_owner_cancels_a_confirmed_redemption_and_stamps_return(): void
    {
        ['owner' => $owner, 'business' => $business, 'reward' => $reward, 'membership' => $membership] = $this->setupBusiness();

        $redemption = app(RedemptionService::class)->staffRedeem(
            $business,
            $membership,
            $reward,
            $owner,
        );

        $this->actingAs($owner);

        Volt::test('redemptions.show', [
            'business' => $business,
            'redemption' => $redemption,
            'context' => $this->contextFor($business, $owner),
        ])
            ->set('cancelReason', 'Salah input.')
            ->call('cancel')
            ->assertHasNoErrors();

        $this->assertSame(RedemptionStatus::Cancelled, $redemption->fresh()->status);
        $this->assertSame(12, (int) $membership->loyaltyWallets()->first()->balance_stamps);
        $this->assertSame(0, (int) $reward->fresh()->redeemed_quantity);
    }

    public function test_staff_from_other_business_cannot_confirm_a_token(): void
    {
        ['business' => $business, 'reward' => $reward, 'customer' => $customer, 'membership' => $membership] = $this->setupBusiness();

        $result = app(RedemptionService::class)->request(
            $business,
            $membership,
            $reward,
            $customer,
        );

        $otherOwner = $this->createCustomer();
        $otherBusiness = $this->createBusinessFor($otherOwner);

        $this->actingAs($otherOwner);

        Volt::test('redemptions.index', [
            'business' => $otherBusiness,
            'context' => $this->contextFor($otherBusiness, $otherOwner),
        ])
            ->set('token', $result['raw_token'])
            ->call('confirm')
            ->assertHasErrors('token');

        $this->assertSame(RedemptionStatus::Pending, $result['redemption']->fresh()->status);
    }
}
