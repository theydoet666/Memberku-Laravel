<?php

namespace App\Models;

use App\Domain\Membership\Enums\MembershipSource;
use App\Domain\Membership\Enums\MembershipStatus;
use Database\Factories\MembershipFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Membership extends Model
{
    /** @use HasFactory<MembershipFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'customer_id',
        'member_number',
        'status',
        'source',
        'joined_at',
        'expires_at',
        'created_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => MembershipStatus::class,
            'source' => MembershipSource::class,
            'joined_at' => 'datetime',
            'expires_at' => 'datetime',
            'created_by' => 'integer',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function card(): HasOne
    {
        return $this->hasOne(MembershipCard::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(MembershipStatusHistory::class)->latest('id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class)->latest('occurred_at');
    }

    public function loyaltyWallets(): HasMany
    {
        return $this->hasMany(LoyaltyWallet::class);
    }

    public function stampLedgers(): HasMany
    {
        return $this->hasMany(StampLedger::class)->latest('posted_at');
    }

    public function rewardRedemptions(): HasMany
    {
        return $this->hasMany(RewardRedemption::class)->latest('requested_at');
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }

    public function isCancelled(): bool
    {
        return $this->status === MembershipStatus::Cancelled;
    }

    public function hasExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
