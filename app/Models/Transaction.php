<?php

namespace App\Models;

use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Transactions\Enums\TransactionStatus;
use Carbon\CarbonInterface;
use Database\Factories\TransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transaction extends Model
{
    /** @use HasFactory<TransactionFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'membership_id',
        'transaction_number',
        'idempotency_key',
        'subtotal',
        'discount_amount',
        'tax_amount',
        'total_amount',
        'refunded_amount',
        'currency',
        'status',
        'occurred_at',
        'completed_at',
        'recorded_by',
        'rule_snapshot',
        'reversed_stamps',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => TransactionStatus::class,
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'occurred_at' => 'datetime',
            'completed_at' => 'datetime',
            'recorded_by' => 'integer',
            'rule_snapshot' => 'array',
            'reversed_stamps' => 'integer',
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

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TransactionItem::class)->orderBy('id');
    }

    public function ledgers(): HasMany
    {
        return $this->hasMany(StampLedger::class)->orderBy('id');
    }

    public function isDraft(): bool
    {
        return $this->status === TransactionStatus::Draft;
    }

    public function isCompleted(): bool
    {
        return $this->status === TransactionStatus::Completed;
    }

    public function canBeReversed(): bool
    {
        return in_array($this->status, [
            TransactionStatus::Completed,
            TransactionStatus::PartiallyRefunded,
        ], true);
    }

    public function isWithinPeriod(?CarbonInterface $moment = null): bool
    {
        $moment ??= now();

        return $this->occurred_at->lte($moment);
    }

    public function earnedStamps(): int
    {
        return (int) $this->ledgers()
            ->where('entry_type', LedgerEntryType::Earn->value)
            ->sum('stamps_delta');
    }
}
