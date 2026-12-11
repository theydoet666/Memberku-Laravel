<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Livewire\Volt\Volt;
use Tests\TestCase;

class RegistrationProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_a_pending_account_and_customer_profile(): void
    {
        Volt::test('auth.register')
            ->set('name', 'Siti Rahma')
            ->set('email', 'siti@example.com')
            ->set('phone', '081234567890')
            ->set('password', 'password')
            ->set('password_confirmation', 'password')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->where('email', 'siti@example.com')->firstOrFail();

        $this->assertSame(UserStatus::Pending, $user->status);
        $this->assertSame('081234567890', $user->phone);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('customer_profiles', [
            'user_id' => $user->getKey(),
        ]);
    }

    public function test_email_verification_activates_the_account(): void
    {
        $user = User::factory()->unverified()->create();

        $this->assertSame(UserStatus::Pending, $user->status);

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->getKey(), 'hash' => sha1($user->email)]
        );

        $this->actingAs($user)->get($verificationUrl);

        $this->assertSame(UserStatus::Active, $user->fresh()->status);
    }

    public function test_unverified_users_are_redirected_to_the_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect(route('verification.notice'));
    }

    public function test_blocked_accounts_cannot_authenticate(): void
    {
        $user = User::factory()->blocked()->create();

        Volt::test('auth.login')
            ->set('email', $user->email)
            ->set('password', 'password')
            ->call('login')
            ->assertHasErrors('email');

        $this->assertGuest();
    }

    public function test_blocked_sessions_are_terminated(): void
    {
        $user = User::factory()->blocked()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
