<?php

namespace App\Domain\Tenant;

use App\Domain\Audit\ActivityLogger;
use App\Models\BusinessCategory;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BusinessCategoryService
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): BusinessCategory
    {
        $this->ensureSuperAdmin($actor);

        Validator::make($data, [
            'name' => ['required', 'string', 'max:100', 'unique:business_categories,name'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ])->validate();

        $category = BusinessCategory::create([
            'name' => trim((string) $data['name']),
            'slug' => $this->uniqueSlug((string) $data['name']),
            'description' => $data['description'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $this->logger->log('business_category.created', $actor, null, $category, [
            'name' => $category->name,
            'slug' => $category->slug,
        ]);

        return $category;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, BusinessCategory $category, array $data): BusinessCategory
    {
        $this->ensureSuperAdmin($actor);

        Validator::make($data, [
            'name' => ['required', 'string', 'max:100', 'unique:business_categories,name,'.$category->getKey()],
            'description' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        $category->fill([
            'name' => trim((string) $data['name']),
            'description' => $data['description'] ?? null,
        ])->save();

        $this->logger->log('business_category.updated', $actor, null, $category, [
            'name' => $category->name,
        ]);

        return $category->refresh();
    }

    public function setActive(User $actor, BusinessCategory $category, bool $active): BusinessCategory
    {
        $this->ensureSuperAdmin($actor);

        if ($category->is_active === $active) {
            return $category;
        }

        $category->forceFill(['is_active' => $active])->save();

        $this->logger->log('business_category.status_changed', $actor, null, $category, [
            'is_active' => $active,
        ]);

        return $category->refresh();
    }

    public function delete(User $actor, BusinessCategory $category): void
    {
        $this->ensureSuperAdmin($actor);

        if ($category->businesses()->exists()) {
            throw ValidationException::withMessages([
                'category' => 'Kategori masih dipakai oleh usaha. Nonaktifkan saja agar data lama tetap valid.',
            ]);
        }

        $this->logger->log('business_category.deleted', $actor, null, $category, [
            'name' => $category->name,
            'slug' => $category->slug,
        ]);

        $category->delete();
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'kategori';
        $slug = $base;
        $suffix = 2;

        while (BusinessCategory::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    private function ensureSuperAdmin(User $actor): void
    {
        if (! $actor->isSuperAdmin()) {
            throw new AuthorizationException('Hanya super admin yang dapat mengelola kategori usaha.');
        }
    }
}
