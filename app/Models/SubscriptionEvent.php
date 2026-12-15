<?php

namespace App\Models;

use App\Domain\Platform\Enums\SubscriptionEventSource;
use App\Domain\Platform\Enums\SubscriptionEventType;
use App\Domain\Platform\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only subscription timeline. Events are not edited or deleted; they
 * describe what happened to a subscription and who (or what) caused it.
 */
class SubscriptionEvent extends Model
{
    protected $fillable = [
        'business_id',
        'business_subscription_id',
        'event_type',
        'from_status',
        'to_status',
        'source',
        'idempotency_key',
        'metadata',
        'actor_user_id',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'event_type' => SubscriptionEventType::class,
            'from_status' => SubscriptionStatus::class,
            'to_status' => SubscriptionStatus::class,
            'source' => SubscriptionEventSource::class,
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Subscription event bersifat append-only dan tidak boleh diubah.');
        });

        static::deleting(function (): void {
            throw new LogicException('Subscription event bersifat append-only dan tidak boleh dihapus.');
        });
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(BusinessSubscription::class, 'business_subscription_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
