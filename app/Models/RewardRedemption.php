<?php

namespace App\Models;

use App\Domain\Loyalty\Enums\AccumulationMode;
use App\Domain\Rewards\Enums\RedemptionStatus;
use Database\Factories\RewardRedemptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class RewardRedemption extends Model
{
    /** @use HasFactory<RewardRedemptionFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'membership_id',
        'loyalty_program_id',
        'loyalty_reward_id',
        'loyalty_wallet_id',
        'redemption_number',
        'stamps_charged',
        'stamps_restored',
        'mode_applied',
        'status',
        'requested_at',
        'confirmed_at',
        'fulfilled_at',
        'cancelled_at',
        'expired_at',
        'requested_by_user_id',
        'confirmed_by_user_id',
        'fulfilled_by_user_id',
        'idempotency_key',
        'cancel_reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'stamps_charged' => 'integer',
            'stamps_restored' => 'integer',
            'mode_applied' => AccumulationMode::class,
            'status' => RedemptionStatus::class,
            'requested_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'fulfilled_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expired_at' => 'datetime',
            'requested_by_user_id' => 'integer',
            'confirmed_by_user_id' => 'integer',
            'fulfilled_by_user_id' => 'integer',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'loyalty_program_id');
    }

    public function reward(): BelongsTo
    {
        return $this->belongsTo(LoyaltyReward::class, 'loyalty_reward_id');
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(LoyaltyWallet::class, 'loyalty_wallet_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_user_id');
    }

    public function fulfiller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fulfilled_by_user_id');
    }

    public function token(): HasOne
    {
        return $this->hasOne(RedemptionToken::class);
    }

    public function ledgers(): HasMany
    {
        return $this->hasMany(StampLedger::class, 'redemption_id')->orderBy('id');
    }

    public function isPending(): bool
    {
        return $this->status === RedemptionStatus::Pending;
    }

    public function isConfirmed(): bool
    {
        return $this->status === RedemptionStatus::Confirmed;
    }

    public function isFulfilled(): bool
    {
        return $this->status === RedemptionStatus::Fulfilled;
    }

    public function isCancelled(): bool
    {
        return $this->status === RedemptionStatus::Cancelled;
    }

    public function isExpired(): bool
    {
        return $this->status === RedemptionStatus::Expired;
    }

    public function canBeFulfilled(): bool
    {
        return $this->status->canBeFulfilled();
    }

    public function canBeCancelled(): bool
    {
        return $this->status->canBeCancelled();
    }
}
