<?php

namespace App\Models;

use App\Domain\Loyalty\Enums\LedgerEntryType;
use Database\Factories\StampLedgerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Append-only stamp ledger. Rows are never updated or deleted; corrections use
 * a new reversal/adjustment entry.
 */
class StampLedger extends Model
{
    /** @use HasFactory<StampLedgerFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'business_id',
        'loyalty_wallet_id',
        'membership_id',
        'loyalty_program_id',
        'transaction_id',
        'redemption_id',
        'entry_type',
        'stamps_delta',
        'balance_after',
        'source_type',
        'source_id',
        'idempotency_key',
        'rule_snapshot',
        'reason',
        'expires_at',
        'actor_user_id',
        'posted_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'entry_type' => LedgerEntryType::class,
            'stamps_delta' => 'integer',
            'balance_after' => 'integer',
            'source_id' => 'integer',
            'redemption_id' => 'integer',
            'rule_snapshot' => 'array',
            'expires_at' => 'datetime',
            'posted_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Stamp ledger bersifat append-only dan tidak boleh diubah.');
        });

        static::deleting(function (): void {
            throw new LogicException('Stamp ledger bersifat append-only dan tidak boleh dihapus.');
        });
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(LoyaltyWallet::class, 'loyalty_wallet_id');
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'loyalty_program_id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function redemption(): BelongsTo
    {
        return $this->belongsTo(RewardRedemption::class, 'redemption_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function consumptions(): HasMany
    {
        return $this->hasMany(StampLotConsumption::class, 'earn_ledger_id');
    }

    public function consumptionLinks(): HasMany
    {
        return $this->hasMany(StampLotConsumption::class, 'consumption_ledger_id');
    }

    public function consumedStamps(): int
    {
        return (int) $this->consumptions()->sum('consumed_stamps');
    }

    public function remainingStamps(): int
    {
        return max(0, (int) $this->stamps_delta - $this->consumedStamps());
    }
}
