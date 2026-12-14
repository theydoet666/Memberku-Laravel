<?php

namespace App\Models;

use App\Domain\Loyalty\Enums\RoundingMode;
use App\Domain\Loyalty\Enums\RuleType;
use Carbon\CarbonInterface;
use Database\Factories\LoyaltyStampRuleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoyaltyStampRule extends Model
{
    /** @use HasFactory<LoyaltyStampRuleFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'loyalty_program_id',
        'name',
        'rule_type',
        'priority',
        'is_active',
        'minimum_amount',
        'amount_step',
        'stamps_per_step',
        'stamps_per_transaction',
        'max_stamps_per_transaction',
        'rounding',
        'item_rule_json',
        'valid_from',
        'valid_until',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'rule_type' => RuleType::class,
            'rounding' => RoundingMode::class,
            'is_active' => 'boolean',
            'priority' => 'integer',
            'minimum_amount' => 'decimal:2',
            'amount_step' => 'decimal:2',
            'stamps_per_step' => 'integer',
            'stamps_per_transaction' => 'integer',
            'max_stamps_per_transaction' => 'integer',
            'item_rule_json' => 'array',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'version' => 'integer',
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

    /**
     * Rule validity is independent from the program period; a rule may be
     * scheduled to start later than the program.
     */
    public function isCurrentlyValid(CarbonInterface $moment): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->valid_from !== null && $moment->lt($this->valid_from)) {
            return false;
        }

        if ($this->valid_until !== null && $moment->gt($this->valid_until)) {
            return false;
        }

        return true;
    }
}
