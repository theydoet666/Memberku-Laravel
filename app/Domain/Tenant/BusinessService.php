<?php

namespace App\Domain\Tenant;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessStatus;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\BusinessUser;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BusinessService
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * Create a business that is owned by the authenticated user.
     *
     * A brand new business starts as pending until a platform super admin
     * activates it. The creator becomes the active owner immediately so the
     * onboarding area can be used while the business is pending.
     *
     * @param  array<string, mixed>  $data
     */
    public function createForOwner(User $owner, array $data): Business
    {
        Validator::make($data, [
            'name' => ['required', 'string', 'max:180'],
            'slug' => ['nullable', 'string', 'max:190', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'business_category_id' => ['required', 'integer', 'exists:business_categories,id'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
            'timezone' => ['nullable', 'string', 'in:Asia/Jakarta,Asia/Makassar,Asia/Jayapura,UTC'],
            'currency' => ['nullable', 'string', 'in:IDR,USD,SGD,MYR'],
        ])->validate();

        return DB::transaction(function () use ($owner, $data): Business {
            $business = Business::create([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['slug'] ?? $data['name']),
                'business_category_id' => $data['business_category_id'] ?? null,
                'description' => $data['description'] ?? null,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'timezone' => $data['timezone'] ?? 'Asia/Jakarta',
                'currency' => $data['currency'] ?? 'IDR',
                'member_number_prefix' => $data['member_number_prefix'] ?? 'MBR',
                'member_number_padding' => $data['member_number_padding'] ?? 5,
                'member_number_format' => $data['member_number_format'] ?? '{prefix}-{number}',
                'status' => BusinessStatus::Pending->value,
            ]);

            BusinessUser::create([
                'business_id' => $business->getKey(),
                'user_id' => $owner->getKey(),
                'role' => BusinessRole::Owner->value,
                'status' => BusinessUserStatus::Active->value,
                'joined_at' => now(),
            ]);

            $this->logger->log('business.created', $owner, $business, $business, [
                'name' => $business->name,
                'slug' => $business->slug,
            ]);

            return $business->refresh();
        });
    }

    /**
     * Update the public business profile.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(Business $business, User $actor, array $data): Business
    {
        $this->ensureEditable($business);

        Gate::forUser($actor)->authorize('update', $business);

        $categoryId = $data['business_category_id'] ?? null;

        if ($categoryId !== null) {
            $categoryExists = BusinessCategory::query()
                ->whereKey($categoryId)
                ->exists();

            if (! $categoryExists) {
                throw ValidationException::withMessages([
                    'business_category_id' => 'Kategori usaha tidak tersedia.',
                ]);
            }
        }

        $attributes = [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'business_category_id' => $categoryId,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'timezone' => $data['timezone'] ?? $business->timezone,
            'currency' => $data['currency'] ?? $business->currency,
        ];

        if (! empty($data['slug']) && $data['slug'] !== $business->slug) {
            $attributes['slug'] = $this->uniqueSlug($data['slug'], $business->getKey());
        }

        $business->fill($attributes)->save();

        $this->logger->log('business.profile_updated', $actor, $business, $business, [
            'changed' => array_keys($attributes),
        ]);

        return $business->refresh();
    }

    /**
     * Update member number and branding settings.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateSettings(Business $business, User $actor, array $data): Business
    {
        $this->ensureEditable($business);

        Gate::forUser($actor)->authorize('update', $business);

        Validator::make($data, [
            'member_number_prefix' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9-]+$/'],
            'member_number_padding' => ['required', 'integer', 'between:3,10'],
            'member_number_format' => ['required', 'string', 'max:60'],
            'brand_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ])->validate();

        $format = (string) $data['member_number_format'];

        if (! str_contains($format, '{number}') || ! str_contains($format, '{prefix}')) {
            throw ValidationException::withMessages([
                'member_number_format' => 'Format wajib memuat placeholder {prefix} dan {number}.',
            ]);
        }

        $business->fill([
            'member_number_prefix' => Str::upper($data['member_number_prefix']),
            'member_number_padding' => (int) $data['member_number_padding'],
            'member_number_format' => $format,
            'brand_color' => $data['brand_color'] ?? null,
        ])->save();

        $this->logger->log('business.settings_updated', $actor, $business, $business, [
            'member_number_prefix' => $business->member_number_prefix,
            'member_number_padding' => $business->member_number_padding,
            'member_number_format' => $business->member_number_format,
        ]);

        return $business->refresh();
    }

    /**
     * Store a validated logo on the public disk and remove the previous file.
     */
    public function updateLogo(Business $business, User $actor, UploadedFile $file): Business
    {
        $this->ensureEditable($business);

        Gate::forUser($actor)->authorize('update', $business);

        Validator::make(['logo' => $file], [
            'logo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ])->validate();

        $disk = Storage::disk('public');
        $directory = 'business-logos/'.$business->getKey();
        $extension = strtolower($file->extension() ?: $file->getClientOriginalExtension() ?: 'png');
        $path = $file->storeAs($directory, 'logo-'.Str::random(12).'.'.$extension, 'public');

        $previous = Business::query()->whereKey($business->getKey())->value('logo_path');

        $business->forceFill(['logo_path' => $path])->save();

        if ($previous !== null && $previous !== $path && $disk->exists($previous)) {
            $disk->delete($previous);
        }

        $this->logger->log('business.logo_updated', $actor, $business, $business, [
            'path' => $path,
        ]);

        return $business->refresh();
    }

    /**
     * Change the tenant lifecycle status. Only the platform super admin may do
     * this, and every change is audited. Archived businesses are terminal.
     */
    public function changeStatus(Business $business, User $actor, BusinessStatus $status): Business
    {
        if (! $actor->isSuperAdmin()) {
            throw new AuthorizationException('Hanya super admin yang dapat mengubah status usaha.');
        }

        if ($business->status === BusinessStatus::Archived) {
            throw ValidationException::withMessages([
                'status' => 'Usaha yang sudah diarsipkan tidak dapat diubah lagi.',
            ]);
        }

        if ($business->status === $status) {
            return $business;
        }

        $previous = $business->status;

        return DB::transaction(function () use ($business, $actor, $status, $previous): Business {
            $business->forceFill(['status' => $status->value])->save();

            $this->logger->log('business.status_changed', $actor, $business, $business, [
                'from' => $previous->value,
                'to' => $status->value,
            ]);

            return $business->refresh();
        });
    }

    /**
     * Generate a globally unique slug, appending a numeric suffix if needed.
     */
    public function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source);

        if ($base === '') {
            $base = 'usaha';
        }

        $base = Str::limit($base, 170, '');
        $slug = $base;
        $suffix = 2;

        while ($this->slugExists($slug, $ignoreId)) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    private function slugExists(string $slug, ?int $ignoreId): bool
    {
        return Business::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
    }

    /**
     * Pending businesses may finish onboarding, active businesses may operate.
     * Suspended and archived tenants are frozen.
     */
    private function ensureEditable(Business $business): void
    {
        if (! $business->isPending() && ! $business->isActive()) {
            throw ValidationException::withMessages([
                'business' => 'Usaha tidak dapat diubah pada status '.$business->status->label().'.',
            ]);
        }
    }
}
