<?php

namespace App\Models;

use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Domain\Tenant\Enums\Permission;
use Database\Factories\BusinessUserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessUser extends Model
{
    /** @use HasFactory<BusinessUserFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'user_id',
        'role',
        'status',
        'invited_by',
        'joined_at',
    ];

    protected function casts(): array
    {
        return [
            'role' => BusinessRole::class,
            'status' => BusinessUserStatus::class,
            'joined_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', BusinessUserStatus::Active->value);
    }

    public function hasPermission(Permission $permission): bool
    {
        return $this->status === BusinessUserStatus::Active
            && $this->role->hasPermission($permission);
    }
}
