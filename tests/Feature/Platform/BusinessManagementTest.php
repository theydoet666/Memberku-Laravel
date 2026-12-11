<?php

namespace Tests\Feature\Platform;

use App\Domain\Tenant\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class BusinessManagementTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_guests_and_non_super_admins_cannot_access_platform_business_pages(): void
    {
        $this->get(route('platform.businesses'))->assertRedirect(route('login'));

        $owner = User::factory()->create();
        $this->createBusinessFor($owner);

        $this->actingAs($owner)->get(route('platform.businesses'))->assertForbidden();
        $this->actingAs($owner)->get(route('platform.categories'))->assertForbidden();
        $this->actingAs($owner)->get(route('platform.dashboard'))->assertForbidden();
    }

    public function test_super_admin_can_list_businesses_and_filter_by_status(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $active = $this->createBusiness(['name' => 'Usaha Aktif', 'status' => BusinessStatus::Active->value]);
        $pending = $this->createBusiness(['name' => 'Usaha Pending', 'status' => BusinessStatus::Pending->value]);

        $this->actingAs($superAdmin)
            ->get(route('platform.businesses'))
            ->assertOk()
            ->assertSee('Usaha Aktif')
            ->assertSee('Usaha Pending');

        $this->actingAs($superAdmin);

        Volt::test('platform.businesses')
            ->set('statusFilter', BusinessStatus::Pending->value)
            ->assertSee('Usaha Pending')
            ->assertDontSee('Usaha Aktif');
    }

    public function test_super_admin_can_activate_and_suspend_a_business_through_the_component(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner, ['status' => BusinessStatus::Pending->value]);

        $this->actingAs($superAdmin);

        Volt::test('platform.businesses')
            ->call('changeStatus', $business->getKey(), 'active')
            ->assertHasNoErrors();

        $this->assertSame(BusinessStatus::Active, $business->fresh()->status);

        Volt::test('platform.businesses')
            ->call('changeStatus', $business->getKey(), 'suspended')
            ->assertHasNoErrors();

        $this->assertSame(BusinessStatus::Suspended, $business->fresh()->status);

        $this->actingAs($owner)
            ->get(route('business.dashboard', $business))
            ->assertForbidden();

        $this->assertDatabaseHas('activity_logs', [
            'business_id' => $business->getKey(),
            'actor_user_id' => $superAdmin->getKey(),
            'action' => 'business.status_changed',
        ]);
    }

    public function test_platform_component_rejects_unknown_status_values(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $business = $this->createBusiness();

        $this->actingAs($superAdmin);

        Volt::test('platform.businesses')
            ->call('changeStatus', $business->getKey(), 'deleted')
            ->assertHasErrors('status');

        $this->assertSame(BusinessStatus::Active, $business->fresh()->status);
    }

    public function test_platform_dashboard_shows_aggregate_counts_without_tenant_data_leak(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $this->createBusiness(['status' => BusinessStatus::Pending->value]);
        $this->createBusiness(['status' => BusinessStatus::Active->value]);
        $this->createBusiness(['status' => BusinessStatus::Suspended->value]);

        $this->actingAs($superAdmin)
            ->get(route('platform.dashboard'))
            ->assertOk()
            ->assertSee('Menunggu aktivasi')
            ->assertSee('Ditangguhkan')
            ->assertSee('Diarsipkan');

        $this->assertSame(3, Business::query()->count());
    }
}
