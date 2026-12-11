<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class SuperAdminTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_super_admin_can_access_the_platform_dashboard(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->get(route('platform.dashboard'))
            ->assertOk()
            ->assertSee('Super Admin');

        $this->assertDatabaseHas('activity_logs', [
            'actor_user_id' => $superAdmin->getKey(),
            'action' => 'platform.admin.access',
        ]);
    }

    public function test_staff_member_cannot_access_the_platform_dashboard(): void
    {
        $business = $this->createBusiness();
        $staff = $this->createCustomer();
        $this->addMember($business, $staff, BusinessRole::Staff);

        $this->actingAs($staff)
            ->get(route('platform.dashboard'))
            ->assertForbidden();
    }

    public function test_customer_cannot_access_the_platform_dashboard(): void
    {
        $this->actingAs($this->createCustomer())
            ->get(route('platform.dashboard'))
            ->assertForbidden();
    }

    public function test_super_admin_is_redirected_away_from_the_account_dashboard(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->get(route('dashboard'))
            ->assertRedirect(route('platform.dashboard'));
    }

    public function test_command_promotes_an_existing_account_to_super_admin(): void
    {
        $user = User::factory()->create();

        $this->artisan('memberku:promote-super-admin', ['email' => $user->email])
            ->assertSuccessful();

        $this->assertSame(PlatformRole::SuperAdmin, $user->fresh()->platform_role);
    }
}
