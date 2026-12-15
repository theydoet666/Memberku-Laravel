<?php

namespace Tests\Feature\Production;

use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Loyalty\StampWalletService;
use App\Domain\Platform\Jobs\RecordQueueHeartbeat;
use App\Domain\Tenant\BusinessContext;
use App\Models\Business;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_security_headers_are_present_on_web_responses(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy');
        $response->assertHeader('Content-Security-Policy');
        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_is_sent_only_for_secure_requests(): void
    {
        $this->get('https://localhost/')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security');
    }

    public function test_platform_audit_component_rejects_non_super_admin(): void
    {
        $this->actingAs($this->createCustomer());

        Volt::test('platform.audit')->assertForbidden();
    }

    public function test_qr_confirmation_is_rate_limited_per_staff_and_business(): void
    {
        ['business' => $business, 'owner' => $owner] = $this->setupRedemptionBusiness();

        $this->actingAs($owner);

        $component = Volt::test('redemptions.index', [
            'business' => $business,
            'context' => $this->contextFor($business, $owner),
        ]);

        foreach (range(1, 10) as $attempt) {
            $component->set('token', 'invalid-token-'.$attempt)->call('confirm');
        }

        $component->set('token', 'invalid-token-final')->call('confirm');

        $component->assertHasErrors('token');
        $this->assertStringContainsString('Terlalu banyak', $component->errors()->first('token'));
    }

    public function test_reward_image_upload_rejects_svg(): void
    {
        Storage::fake('public');

        ['business' => $business, 'owner' => $owner, 'reward' => $reward] = $this->setupRedemptionBusiness();

        $this->actingAs($owner);

        Volt::test('rewards.show', [
            'business' => $business,
            'reward' => $reward,
            'context' => $this->contextFor($business, $owner),
        ])
            ->set('image', UploadedFile::fake()->create('reward.svg', 10, 'image/svg+xml'))
            ->call('uploadImage')
            ->assertHasErrors('image');
    }

    public function test_legal_pages_are_accessible_with_security_headers(): void
    {
        $this->get(route('legal.privacy'))
            ->assertOk()
            ->assertSee('Kebijakan Privasi')
            ->assertHeader('X-Frame-Options', 'DENY');

        $this->get(route('legal.terms'))
            ->assertOk()
            ->assertSee('Syarat & Ketentuan')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_session_cookie_security_defaults_are_hardened(): void
    {
        $this->assertTrue((bool) config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
    }

    public function test_platform_health_check_reports_alert_when_heartbeats_are_missing_and_passes_when_healthy(): void
    {
        Log::spy();

        $this->assertSame(1, Artisan::call('memberku:check-platform-health'));
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => $message === 'platform.health.alert')->once();

        Artisan::call('memberku:heartbeat');
        RecordQueueHeartbeat::dispatchSync();

        $this->assertSame(0, Artisan::call('memberku:check-platform-health'));
    }

    /**
     * @return array{business: Business, owner: User, program: LoyaltyProgram, reward: LoyaltyReward, membership: Membership}
     */
    private function setupRedemptionBusiness(): array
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
            'idempotency_key' => 'security:'.Str::uuid()->toString(),
        ]);

        return compact('business', 'owner', 'program', 'reward', 'membership');
    }

    private function contextFor(Business $business, User $user): BusinessContext
    {
        return new BusinessContext(
            $business,
            $business->businessUsers()->where('user_id', $user->getKey())->firstOrFail(),
        );
    }
}
