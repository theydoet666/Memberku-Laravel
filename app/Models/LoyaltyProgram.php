<?php

namespace App\Models;

use App\Domain\Loyalty\Enums\AccumulationMode;
use App\Domain\Loyalty\Enums\ExpiryMode;
use App\Domain\Loyalty\Enums\ProgramStatus;
use App\Domain\Loyalty\Enums\StackingMode;
use Carbon\CarbonInterface;
use Database\Factories\LoyaltyProgramFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class LoyaltyProgram extends Model
{
    /** @use HasFactory<LoyaltyProgramFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'name',
        'description',
        'status',
        'starts_at',
        'ends_at',
        'timezone',
        'accumulation_mode',
        'expiry_mode',
        'expiry_days',
        'expiry_at',
        'stacking_mode',
        'priority',
        'minimum_transaction_amount',
        'max_stamps_per_transaction',
        'current_version',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProgramStatus::class,
            'accumulation_mode' => AccumulationMode::class,
            'expiry_mode' => ExpiryMode::class,
            'stacking_mode' => StackingMode::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'expiry_at' => 'datetime',
            'expiry_days' => 'integer',
            'priority' => 'integer',
            'minimum_transaction_amount' => 'decimal:2',
            'max_stamps_per_transaction' => 'integer',
            'current_version' => 'integer',
            'created_by' => 'integer',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function rules(): HasMany
    {
        return $this->hasMany(LoyaltyStampRule::class)->orderBy('priority')->orderBy('id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(LoyaltyProgramVersion::class)->latest('version_number');
    }

    public function wallets(): HasMany
    {
        return $this->hasMany(LoyaltyWallet::class);
    }

    public function ledgers(): HasMany
    {
        return $this->hasMany(StampLedger::class);
    }

    public function rewards(): HasMany
    {
        return $this->hasMany(LoyaltyReward::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(RewardRedemption::class);
    }

    public function isActive(): bool
    {
        return $this->status === ProgramStatus::Active;
    }

    public function scopeActive($query)
    {
        return $query->where('status', ProgramStatus::Active->value);
    }

    public function isDraft(): bool
    {
        return $this->status === ProgramStatus::Draft;
    }

    public function isEnded(): bool
    {
        return $this->status === ProgramStatus::Ended;
    }

    public function isConfigLocked(): bool
    {
        return $this->isEnded();
    }

    /**
     * Whether a transaction timestamp falls inside the program period.
     */
    public function isWithinPeriod(?CarbonInterface $moment = null): bool
    {
        $moment ??= now();

        if ($this->starts_at !== null && $moment->lt($this->starts_at)) {
            return false;
        }

        if ($this->ends_at !== null && $moment->gt($this->ends_at)) {
            return false;
        }

        return true;
    }

    /**
     * @return Collection<int, LoyaltyStampRule>
     */
    public function rulesInEvaluationOrder(): Collection
    {
        return $this->rules()
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('id')
            ->get();
    }
}
