<?php

namespace Tests\Feature\Identity;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_login_is_audited_without_sensitive_credentials(): void
    {
        $user = User::factory()->create();

        Volt::test('auth.login')
            ->set('email', $user->email)
            ->set('password', 'password')
            ->call('login')
            ->assertHasNoErrors();

        $log = ActivityLog::query()
            ->where('action', 'auth.login')
            ->firstOrFail();

        $this->assertSame($user->getKey(), $log->actor_user_id);
        $this->assertSame($user->getKey(), $log->subject_id);
        $this->assertArrayNotHasKey('password', $log->metadata ?? []);
        $this->assertArrayNotHasKey('email', $log->metadata ?? []);
    }

    public function test_logout_is_audited(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('logout'));

        $this->assertDatabaseHas('activity_logs', [
            'actor_user_id' => $user->getKey(),
            'action' => 'auth.logout',
        ]);
    }
}
