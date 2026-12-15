<?php

namespace App\Models;

use App\Domain\Tenant\Enums\BusinessStatus;
use Database\Factories\BusinessFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Business extends Model
{
    /** @use HasFactory<BusinessFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'business_category_id',
        'description',
        'logo_path',
        'brand_color',
        'email',
        'phone',
        'address',
        'timezone',
        'currency',
        'member_number_prefix',
        'member_number_padding',
        'member_number_format',
        'member_number_sequence',
        'transaction_number_sequence',
        'redemption_number_sequence',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => BusinessStatus::class,
            'member_number_padding' => 'integer',
            'member_number_sequence' => 'integer',
            'transaction_number_sequence' => 'integer',
            'redemption_number_sequence' => 'integer',
            'deleted_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BusinessCategory::class, 'business_category_id');
    }

    public function businessUsers(): HasMany
    {
        return $this->hasMany(BusinessUser::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(BusinessInvitation::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function loyaltyPrograms(): HasMany
    {
        return $this->hasMany(LoyaltyProgram::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function loyaltyWallets(): HasMany
    {
        return $this->hasMany(LoyaltyWallet::class);
    }

    public function loyaltyRewards(): HasMany
    {
        return $this->hasMany(LoyaltyReward::class);
    }

    public function rewardRedemptions(): HasMany
    {
        return $this->hasMany(RewardRedemption::class);
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(BusinessSubscription::class);
    }

    public function subscriptionEvents(): HasMany
    {
        return $this->hasMany(SubscriptionEvent::class);
    }

    public function usageCounters(): HasMany
    {
        return $this->hasMany(SubscriptionUsageCounter::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'business_users')
            ->withPivot(['role', 'status', 'invited_by', 'joined_at'])
            ->withTimestamps();
    }

    public function isActive(): bool
    {
        return $this->status === BusinessStatus::Active;
    }

    public function isPending(): bool
    {
        return $this->status === BusinessStatus::Pending;
    }

    public function isSuspended(): bool
    {
        return $this->status === BusinessStatus::Suspended;
    }

    public function isArchived(): bool
    {
        return $this->status === BusinessStatus::Archived;
    }

    /**
     * Preview the member number format without touching the database.
     */
    public function memberNumberPreview(): string
    {
        $number = str_pad('1', max(1, $this->member_number_padding), '0', STR_PAD_LEFT);

        return str_replace(
            ['{prefix}', '{number}'],
            [$this->member_number_prefix, $number],
            $this->member_number_format,
        );
    }
}
