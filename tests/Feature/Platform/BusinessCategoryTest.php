<?php

namespace Tests\Feature\Platform;

use App\Domain\Tenant\BusinessCategoryService;
use App\Models\BusinessCategory;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class BusinessCategoryTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_super_admin_can_create_update_deactivate_and_delete_a_category(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $service = app(BusinessCategoryService::class);

        $category = $service->create($superAdmin, [
            'name' => 'Pet Shop',
            'description' => 'Toko hewan peliharaan',
        ]);

        $this->assertSame('pet-shop', $category->slug);
        $this->assertTrue($category->is_active);

        $this->assertDatabaseHas('activity_logs', [
            'actor_user_id' => $superAdmin->getKey(),
            'action' => 'business_category.created',
        ]);

        $service->update($superAdmin, $category, [
            'name' => 'Pet Shop & Grooming',
            'description' => 'Toko dan perawatan hewan',
        ]);

        $this->assertSame('Pet Shop & Grooming', $category->fresh()->name);
        $this->assertSame('pet-shop', $category->fresh()->slug);

        $service->setActive($superAdmin, $category, false);
        $this->assertFalse($category->fresh()->is_active);

        $service->delete($superAdmin, $category->fresh());

        $this->assertDatabaseMissing('business_categories', ['id' => $category->getKey()]);

        $this->assertDatabaseHas('activity_logs', [
            'actor_user_id' => $superAdmin->getKey(),
            'action' => 'business_category.deleted',
        ]);
    }

    public function test_duplicate_category_names_are_rejected(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $service = app(BusinessCategoryService::class);

        $service->create($superAdmin, ['name' => 'Barbershop']);

        $this->expectException(ValidationException::class);

        $service->create($superAdmin, ['name' => 'barbershop']);
    }

    public function test_category_that_is_used_by_a_business_cannot_be_deleted(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $category = $this->createCategory();
        $this->createBusiness(['business_category_id' => $category->getKey()]);

        $this->expectException(ValidationException::class);

        app(BusinessCategoryService::class)->delete($superAdmin, $category);
    }

    public function test_non_super_admins_cannot_manage_categories(): void
    {
        $owner = User::factory()->create();

        $this->expectException(AuthorizationException::class);

        app(BusinessCategoryService::class)->create($owner, ['name' => 'Kategori Baru']);
    }

    public function test_category_pages_enforce_super_admin_access(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $owner = User::factory()->create();

        $this->actingAs($superAdmin)
            ->get(route('platform.categories'))
            ->assertOk()
            ->assertSee('Retail & Toko');

        $this->actingAs($owner)
            ->get(route('platform.categories'))
            ->assertForbidden();
    }

    public function test_category_component_can_create_edit_and_toggle_categories(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin);

        $component = Volt::test('platform.categories')
            ->set('name', 'Studio Foto')
            ->set('description', 'Jasa fotografi')
            ->call('create')
            ->assertHasNoErrors();

        $category = BusinessCategory::query()->where('name', 'Studio Foto')->firstOrFail();

        $component
            ->call('startEdit', $category->getKey())
            ->set('editName', 'Studio Foto & Video')
            ->call('saveEdit')
            ->assertHasNoErrors();

        $this->assertSame('Studio Foto & Video', $category->fresh()->name);

        $component->call('toggleActive', $category->getKey())->assertHasNoErrors();
        $this->assertFalse($category->fresh()->is_active);

        $component->call('deleteCategory', $category->getKey())->assertHasNoErrors();
        $this->assertDatabaseMissing('business_categories', ['id' => $category->getKey()]);
    }
}
