<?php

namespace Tests\Feature\Tenant;

use App\Domain\Tenant\BusinessService;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class BusinessOnboardingTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_verified_user_can_create_a_pending_business_and_becomes_owner(): void
    {
        $user = User::factory()->create();
        $category = $this->createCategory();

        $this->actingAs($user);

        Volt::test('business.register')
            ->set('name', 'Kopi Nusantara')
            ->set('slug', 'kopi-nusantara')
            ->set('business_category_id', $category->getKey())
            ->set('timezone', 'Asia/Jakarta')
            ->set('currency', 'IDR')
            ->call('create')
            ->assertHasNoErrors()
            ->assertRedirect(route('business.onboarding', ['business' => 'kopi-nusantara']));

        $business = Business::query()->where('slug', 'kopi-nusantara')->firstOrFail();

        $this->assertSame(BusinessStatus::Pending, $business->status);
        $this->assertSame($category->getKey(), $business->business_category_id);

        $this->assertDatabaseHas('business_users', [
            'business_id' => $business->getKey(),
            'user_id' => $user->getKey(),
            'role' => BusinessRole::Owner->value,
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'business_id' => $business->getKey(),
            'actor_user_id' => $user->getKey(),
            'action' => 'business.created',
        ]);
    }

    public function test_business_creation_requires_a_category_and_a_valid_slug(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Volt::test('business.register')
            ->set('name', 'Usaha Tanpa Kategori')
            ->set('slug', '')
            ->set('business_category_id', null)
            ->call('create')
            ->assertHasErrors(['slug', 'business_category_id']);

        $this->assertDatabaseCount('businesses', 0);
    }

    public function test_slug_generation_appends_a_suffix_when_duplicated(): void
    {
        $service = app(BusinessService::class);
        $user = User::factory()->create();
        $category = $this->createCategory();

        $first = $service->createForOwner($user, [
            'name' => 'Kopi Senja',
            'business_category_id' => $category->getKey(),
        ]);

        $second = $service->createForOwner($user, [
            'name' => 'Kopi Senja',
            'business_category_id' => $category->getKey(),
        ]);

        $this->assertSame('kopi-senja', $first->slug);
        $this->assertSame('kopi-senja-2', $second->slug);
    }

    public function test_guests_and_unverified_users_cannot_open_the_business_registration_page(): void
    {
        $this->get(route('businesses.create'))->assertRedirect(route('login'));

        $unverified = User::factory()->unverified()->create();

        $this->actingAs($unverified)
            ->get(route('businesses.create'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_pending_business_owner_can_open_the_onboarding_page(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner, ['status' => BusinessStatus::Pending->value]);

        $this->actingAs($owner)
            ->get(route('business.onboarding', $business))
            ->assertOk()
            ->assertSee('Menunggu aktivasi')
            ->assertSee($business->name);
    }

    public function test_non_owner_members_cannot_open_the_onboarding_page(): void
    {
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $business = $this->createBusinessFor($owner, ['status' => BusinessStatus::Pending->value]);

        $this->addMember($business, $manager, BusinessRole::Manager);

        $this->actingAs($manager)
            ->get(route('business.onboarding', $business))
            ->assertForbidden();
    }

    public function test_customers_cannot_open_the_onboarding_page(): void
    {
        $owner = User::factory()->create();
        $customer = User::factory()->create();
        $business = $this->createBusinessFor($owner, ['status' => BusinessStatus::Pending->value]);

        $this->actingAs($customer)
            ->get(route('business.onboarding', $business))
            ->assertForbidden();
    }

    public function test_pending_business_cannot_enter_the_operational_dashboard(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner, ['status' => BusinessStatus::Pending->value]);

        $this->actingAs($owner)
            ->get(route('business.dashboard', $business))
            ->assertForbidden();
    }

    public function test_suspended_and_archived_businesses_block_the_onboarding_page(): void
    {
        $owner = User::factory()->create();

        foreach ([BusinessStatus::Suspended, BusinessStatus::Archived] as $status) {
            $business = $this->createBusinessFor($owner, ['status' => $status->value]);

            $this->actingAs($owner)
                ->get(route('business.onboarding', $business))
                ->assertForbidden();
        }
    }

    public function test_owner_can_update_the_profile_while_pending(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner, ['status' => BusinessStatus::Pending->value]);
        $category = $this->createCategory();

        $this->actingAs($owner);

        Volt::test('business.settings', ['business' => $business])
            ->set('name', 'Kopi Nusantara Baru')
            ->set('description', 'Deskripsi baru')
            ->set('business_category_id', $category->getKey())
            ->call('saveProfile')
            ->assertHasNoErrors();

        $business->refresh();

        $this->assertSame('Kopi Nusantara Baru', $business->name);
        $this->assertSame($category->getKey(), $business->business_category_id);

        $this->assertDatabaseHas('activity_logs', [
            'business_id' => $business->getKey(),
            'action' => 'business.profile_updated',
        ]);
    }

    public function test_manager_cannot_update_the_business_profile(): void
    {
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $business = $this->createBusinessFor($owner);
        $this->addMember($business, $manager, BusinessRole::Manager);

        $this->expectException(AuthorizationException::class);

        app(BusinessService::class)->updateProfile($business, $manager, [
            'name' => 'Diubah Manager',
            'business_category_id' => $business->business_category_id,
        ]);
    }

    public function test_suspended_business_rejects_profile_updates_even_for_owner(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner, ['status' => BusinessStatus::Suspended->value]);

        $this->expectException(ValidationException::class);

        app(BusinessService::class)->updateProfile($business, $owner, [
            'name' => 'Tidak Boleh',
            'business_category_id' => $business->business_category_id,
        ]);
    }

    public function test_owner_can_update_member_number_and_branding_settings(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner);

        $updated = app(BusinessService::class)->updateSettings($business, $owner, [
            'member_number_prefix' => 'kopi',
            'member_number_padding' => 6,
            'member_number_format' => '{prefix}-{number}',
            'brand_color' => '#112233',
        ]);

        $this->assertSame('KOPI', $updated->member_number_prefix);
        $this->assertSame(6, $updated->member_number_padding);
        $this->assertSame('KOPI-000001', $updated->memberNumberPreview());
        $this->assertSame('#112233', $updated->brand_color);

        $this->assertDatabaseHas('activity_logs', [
            'business_id' => $business->getKey(),
            'action' => 'business.settings_updated',
        ]);
    }

    public function test_member_number_format_requires_both_placeholders(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner);

        $this->expectException(ValidationException::class);

        app(BusinessService::class)->updateSettings($business, $owner, [
            'member_number_prefix' => 'MBR',
            'member_number_padding' => 5,
            'member_number_format' => '{number}',
        ]);
    }

    public function test_member_number_padding_must_be_between_three_and_ten(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner);

        $this->expectException(ValidationException::class);

        app(BusinessService::class)->updateSettings($business, $owner, [
            'member_number_prefix' => 'MBR',
            'member_number_padding' => 2,
            'member_number_format' => '{prefix}-{number}',
        ]);
    }

    public function test_valid_logo_upload_is_stored_on_the_public_disk(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner);

        $updated = app(BusinessService::class)->updateLogo(
            $business,
            $owner,
            UploadedFile::fake()->image('logo.png', 300, 300),
        );

        $this->assertNotNull($updated->logo_path);
        $this->assertStringStartsWith('business-logos/'.$business->getKey().'/', $updated->logo_path);
        Storage::disk('public')->assertExists($updated->logo_path);

        $this->assertDatabaseHas('activity_logs', [
            'business_id' => $business->getKey(),
            'action' => 'business.logo_updated',
        ]);
    }

    public function test_logo_upload_rejects_invalid_mime_and_oversized_files(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner);
        $service = app(BusinessService::class);

        try {
            $service->updateLogo($business, $owner, UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'));
            $this->fail('PDF harus ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('logo', $exception->errors());
        }

        try {
            $service->updateLogo($business, $owner, UploadedFile::fake()->image('besar.png')->size(3000));
            $this->fail('File di atas 2 MB harus ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('logo', $exception->errors());
        }

        $this->assertNull($business->fresh()->logo_path);
    }

    public function test_replacing_a_logo_removes_the_previous_file(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner);
        $service = app(BusinessService::class);

        $first = $service->updateLogo($business, $owner, UploadedFile::fake()->image('logo.png'));
        $firstPath = $first->logo_path;

        Storage::disk('public')->assertExists($firstPath);

        $second = $service->updateLogo($business, $owner, UploadedFile::fake()->image('logo-2.png'));

        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($second->logo_path);
    }

    public function test_tenant_owner_cannot_change_the_business_status(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner, ['status' => BusinessStatus::Pending->value]);

        $this->expectException(AuthorizationException::class);

        app(BusinessService::class)->changeStatus($business, $owner, BusinessStatus::Active);
    }

    public function test_super_admin_activation_enables_tenant_operations_and_is_audited(): void
    {
        $owner = User::factory()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $business = $this->createBusinessFor($owner, ['status' => BusinessStatus::Pending->value]);

        app(BusinessService::class)->changeStatus($business, $superAdmin, BusinessStatus::Active);

        $this->assertSame(BusinessStatus::Active, $business->fresh()->status);

        $this->assertDatabaseHas('activity_logs', [
            'business_id' => $business->getKey(),
            'actor_user_id' => $superAdmin->getKey(),
            'action' => 'business.status_changed',
        ]);

        $this->actingAs($owner)
            ->get(route('business.dashboard', $business))
            ->assertOk();
    }

    public function test_archived_business_status_is_terminal(): void
    {
        $owner = User::factory()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $business = $this->createBusinessFor($owner, ['status' => BusinessStatus::Archived->value]);

        $this->expectException(ValidationException::class);

        app(BusinessService::class)->changeStatus($business, $superAdmin, BusinessStatus::Active);
    }

    public function test_business_entry_routes_pending_owners_to_onboarding(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner, ['status' => BusinessStatus::Pending->value]);

        $this->actingAs($owner)
            ->get(route('business.entry'))
            ->assertRedirect(route('business.onboarding', $business));
    }

    public function test_business_entry_routes_active_owners_to_the_dashboard(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner);

        $this->actingAs($owner)
            ->get(route('business.entry'))
            ->assertRedirect(route('business.dashboard', $business));
    }

    public function test_other_tenant_owners_cannot_reach_another_business_onboarding_or_settings(): void
    {
        $ownerA = User::factory()->create();
        $businessA = $this->createBusinessFor($ownerA, ['status' => BusinessStatus::Pending->value]);

        $ownerB = User::factory()->create();
        $this->createBusinessFor($ownerB);

        $this->actingAs($ownerB)
            ->get(route('business.onboarding', $businessA))
            ->assertForbidden();

        $this->actingAs($ownerB)
            ->get(route('business.settings', $businessA))
            ->assertForbidden();

        $this->actingAs($ownerB)
            ->get(route('business.team', $businessA))
            ->assertForbidden();

        $this->actingAs($ownerB)
            ->get(route('business.dashboard', $businessA))
            ->assertForbidden();
    }

    public function test_suspended_business_blocks_operational_routes_for_its_own_members(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusinessFor($owner);

        app(BusinessService::class)->changeStatus(
            $business,
            User::factory()->superAdmin()->create(),
            BusinessStatus::Suspended,
        );

        foreach (['business.dashboard', 'business.settings', 'business.team'] as $routeName) {
            $this->actingAs($owner)
                ->get(route($routeName, $business))
                ->assertForbidden();
        }
    }
}
