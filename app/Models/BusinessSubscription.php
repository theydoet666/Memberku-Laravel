<?php

namespace App\Models;

use App\Domain\Platform\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusinessSubscription extends Model
{
    protected $fillable = [
        'business_id',
        'subscription_plan_id',
        'status',
        'billing_provider',
        'external_customer_id',
        'external_subscription_id',
        'trial_ends_at',
        'current_period_start',
        'current_period_end',
        'cancel_at_period_end',
        'past_due_at',
        'grace_ends_at',
        'suspended_at',
        'cancelled_at',
        'ended_at',
        'billing_notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'trial_ends_at' => 'datetime',
            'current_period_start' => 'date',
            'current_period_end' => 'date',
            'cancel_at_period_end' => 'boolean',
            'past_due_at' => 'datetime',
            'grace_ends_at' => 'datetime',
            'suspended_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(SubscriptionEvent::class)->orderByDesc('occurred_at')->orderByDesc('id');
    }

    public function usageCounters(): HasMany
    {
        return $this->hasMany(SubscriptionUsageCounter::class, 'business_id', 'business_id');
    }

    public function allowsAccess(): bool
    {
        return $this->status->allowsAccess();
    }

    public function isOnTrial(): bool
    {
        return $this->status === SubscriptionStatus::Trial;
    }

    public function isCancelScheduled(): bool
    {
        return $this->cancel_at_period_end;
    }

    public function trialEndsSoon(int $days = 7): bool
    {
        return $this->isOnTrial()
            && $this->trial_ends_at !== null
            && $this->trial_ends_at->isBetween(now(), now()->addDays($days));
    }
}
