<?php

namespace App\Models;

use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Loyalty\Enums\WalletStatus;
use Carbon\CarbonInterface;
use Database\Factories\LoyaltyWalletFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class LoyaltyWallet extends Model
{
    /** @use HasFactory<LoyaltyWalletFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'membership_id',
        'loyalty_program_id',
        'cycle_number',
        'balance_stamps',
        'lifetime_earned',
        'lifetime_redeemed',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'cycle_number' => 'integer',
            'balance_stamps' => 'integer',
            'lifetime_earned' => 'integer',
            'lifetime_redeemed' => 'integer',
            'status' => WalletStatus::class,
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

    public function ledgers(): HasMany
    {
        return $this->hasMany(StampLedger::class)->orderBy('id');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(RewardRedemption::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', WalletStatus::Active->value);
    }

    public function isActive(): bool
    {
        return $this->status === WalletStatus::Active;
    }

    /**
     * The nearest future expiry among the wallet's remaining earn lots, or null
     * when no stamps are set to expire.
     */
    public function nextExpiry(): ?CarbonInterface
    {
        $earliest = StampLedger::query()
            ->where('loyalty_wallet_id', $this->getKey())
            ->where('entry_type', LedgerEntryType::Earn->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', now())
            ->where('stamps_delta', '>', 0)
            ->orderBy('expires_at')
            ->value('expires_at');

        return $earliest === null ? null : Carbon::parse($earliest);
    }
}
