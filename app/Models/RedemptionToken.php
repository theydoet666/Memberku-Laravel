<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\RedemptionTokenFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RedemptionToken extends Model
{
    /** @use HasFactory<RedemptionTokenFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'business_id',
        'reward_redemption_id',
        'token_hash',
        'expires_at',
        'consumed_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function redemption(): BelongsTo
    {
        return $this->belongsTo(RewardRedemption::class, 'reward_redemption_id');
    }

    public function isConsumed(): bool
    {
        return $this->consumed_at !== null;
    }

    public function isExpired(?CarbonInterface $moment = null): bool
    {
        $moment ??= now();

        return $this->expires_at->lte($moment);
    }

    public function isUsable(?CarbonInterface $moment = null): bool
    {
        return ! $this->isConsumed() && ! $this->isExpired($moment);
    }

    public static function hashToken(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    public function matches(string $rawToken): bool
    {
        return hash_equals($this->token_hash, self::hashToken($rawToken));
    }
}
