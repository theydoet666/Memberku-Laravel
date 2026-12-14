<?php

namespace App\Models;

use App\Domain\Loyalty\Enums\AccumulationMode;
use App\Domain\Rewards\Enums\RedemptionStatus;
use App\Domain\Rewards\Enums\RewardStatus;
use Carbon\CarbonInterface;
use Database\Factories\LoyaltyRewardFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LoyaltyReward extends Model
{
    /** @use HasFactory<LoyaltyRewardFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'loyalty_program_id',
        'name',
        'description',
        'image_path',
        'stamp_cost',
        'stock_quantity',
        'redeemed_quantity',
        'max_per_member',
        'active_from',
        'active_until',
        'redemption_mode',
        'status',
        'terms',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'stamp_cost' => 'integer',
            'stock_quantity' => 'integer',
            'redeemed_quantity' => 'integer',
            'max_per_member' => 'integer',
            'active_from' => 'datetime',
            'active_until' => 'datetime',
            'redemption_mode' => AccumulationMode::class,
            'status' => RewardStatus::class,
            'sort_order' => 'integer',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'loyalty_program_id');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(RewardRedemption::class)->latest('requested_at');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', RewardStatus::Active->value);
    }

    public function scopeCatalog(Builder $query): Builder
    {
        return $query->active()->orderBy('sort_order')->orderBy('name');
    }

    public function isActive(): bool
    {
        return $this->status === RewardStatus::Active;
    }

    public function isDraft(): bool
    {
        return $this->status === RewardStatus::Draft;
    }

    public function isEnded(): bool
    {
        return $this->status === RewardStatus::Ended;
    }

    public function isWithinPeriod(?CarbonInterface $moment = null): bool
    {
        $moment ??= now();

        if ($this->active_from !== null && $moment->lt($this->active_from)) {
            return false;
        }

        if ($this->active_until !== null && $moment->gt($this->active_until)) {
            return false;
        }

        return true;
    }

    /**
     * The reward can override the program accumulation mode. Null means the
     * program configuration applies.
     */
    public function effectiveMode(): AccumulationMode
    {
        return $this->redemption_mode
            ?? $this->program?->accumulation_mode
            ?? AccumulationMode::DeductCost;
    }

    public function hasUnlimitedStock(): bool
    {
        return $this->stock_quantity === null;
    }

    public function availableStock(): ?int
    {
        if ($this->stock_quantity === null) {
            return null;
        }

        return max(0, (int) $this->stock_quantity - (int) $this->redeemed_quantity);
    }

    public function isSoldOut(): bool
    {
        return $this->stock_quantity !== null && $this->redeemed_quantity >= $this->stock_quantity;
    }

    /**
     * Number of redemptions still allowed for a member, or null when unlimited.
     * Pending, confirmed, and fulfilled redemptions count towards the limit.
     */
    public function remainingQuotaFor(int $membershipId, ?int $ignoreRedemptionId = null): ?int
    {
        if ($this->max_per_member === null) {
            return null;
        }

        $used = $this->redemptions()
            ->where('membership_id', $membershipId)
            ->when($ignoreRedemptionId !== null, function ($query) use ($ignoreRedemptionId): void {
                $query->whereKeyNot($ignoreRedemptionId);
            })
            ->whereIn('status', [
                RedemptionStatus::Pending->value,
                RedemptionStatus::Confirmed->value,
                RedemptionStatus::Fulfilled->value,
            ])
            ->count();

        return max(0, (int) $this->max_per_member - $used);
    }
}
