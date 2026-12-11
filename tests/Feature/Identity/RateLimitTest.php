<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_is_rate_limited_after_five_failures(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            Volt::test('auth.login')
                ->set('email', $user->email)
                ->set('password', 'wrong-password')
                ->call('login')
                ->assertHasErrors('email');
        }

        $component = Volt::test('auth.login')
            ->set('email', $user->email)
            ->set('password', 'wrong-password')
            ->call('login');

        $component->assertHasErrors('email');
        $this->assertStringContainsString('Too many login attempts', $component->errors()->first('email'));
        $this->assertGuest();
    }

    public function test_registration_is_rate_limited_per_ip(): void
    {
        foreach (range(1, 5) as $attempt) {
            Volt::test('auth.register')
                ->set('name', 'Spam User')
                ->set('email', 'spam'.$attempt.'@example.com')
                ->set('password', 'password')
                ->set('password_confirmation', 'different-password')
                ->call('register')
                ->assertHasErrors('password');
        }

        $component = Volt::test('auth.register')
            ->set('name', 'Spam User')
            ->set('email', 'spam6@example.com')
            ->set('password', 'password')
            ->set('password_confirmation', 'different-password')
            ->call('register');

        $component->assertHasErrors('email');
        $this->assertStringContainsString('Terlalu banyak percobaan', $component->errors()->first('email'));
    }

    public function test_password_reset_requests_are_rate_limited(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            Volt::test('auth.forgot-password')
                ->set('email', $user->email)
                ->call('sendPasswordResetLink');
        }

        $component = Volt::test('auth.forgot-password')
            ->set('email', $user->email)
            ->call('sendPasswordResetLink');

        $component->assertHasErrors('email');
        $this->assertStringContainsString('Terlalu banyak permintaan reset password', $component->errors()->first('email'));
    }
}
