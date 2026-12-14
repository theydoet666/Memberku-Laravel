<?php

namespace App\Models;

use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Notifications\NotificationPreferences;
use App\Domain\Tenant\Enums\BusinessStatus;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Domain\Tenant\Enums\Permission;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * Status and platform_role are intentionally not mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'platform_role' => PlatformRole::class,
            'notification_preferences' => 'array',
        ];
    }

    public function customerProfile(): HasOne
    {
        return $this->hasOne(CustomerProfile::class);
    }

    public function businessUsers(): HasMany
    {
        return $this->hasMany(BusinessUser::class);
    }

    public function businesses(): BelongsToMany
    {
        return $this->belongsToMany(Business::class, 'business_users')
            ->withPivot(['role', 'status', 'invited_by', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * Only memberships that are active inside an active business.
     */
    public function activeBusinesses(): BelongsToMany
    {
        return $this->businesses()
            ->wherePivot('status', BusinessUserStatus::Active->value)
            ->where('businesses.status', BusinessStatus::Active->value);
    }

    public function activeBusinessUsers(): HasMany
    {
        return $this->businessUsers()
            ->where('status', BusinessUserStatus::Active->value);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class, 'customer_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function unreadNotificationsCount(): int
    {
        return $this->notifications()->unread()->count();
    }

    public function notificationPreferences(): NotificationPreferences
    {
        return NotificationPreferences::fromArray($this->notification_preferences);
    }

    public function membershipAt(Business|int $business): ?Membership
    {
        $businessId = $business instanceof Business ? $business->getKey() : $business;

        return $this->memberships()
            ->where('business_id', $businessId)
            ->first();
    }

    public function membershipFor(Business|int $business): ?BusinessUser
    {
        $businessId = $business instanceof Business ? $business->getKey() : $business;

        return $this->businessUsers()
            ->where('business_id', $businessId)
            ->where('status', BusinessUserStatus::Active->value)
            ->first();
    }

    public function hasBusinessPermission(Business|int $business, Permission|string $permission): bool
    {
        $permission = $permission instanceof Permission
            ? $permission
            : Permission::from($permission);

        return $this->membershipFor($business)?->hasPermission($permission) ?? false;
    }

    public function isSuperAdmin(): bool
    {
        return $this->platform_role === PlatformRole::SuperAdmin;
    }

    public function isBlocked(): bool
    {
        return $this->status === UserStatus::Blocked;
    }

    public function isCustomer(): bool
    {
        return ! $this->isSuperAdmin()
            && $this->activeBusinessUsers()->doesntExist();
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->map(fn (string $name) => Str::of($name)->substr(0, 1))
            ->implode('');
    }
}
