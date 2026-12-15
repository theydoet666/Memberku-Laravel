<?php

namespace App\Models;

use App\Domain\Platform\Enums\BillingInterval;
use App\Domain\Platform\Enums\PlanFeature;
use App\Domain\Platform\Enums\UsageMetric;
use Database\Factories\SubscriptionPlanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    /** @use HasFactory<SubscriptionPlanFactory> */
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'description',
        'price_amount',
        'currency',
        'billing_interval',
        'trial_days',
        'staff_limit',
        'member_limit',
        'program_limit',
        'monthly_transaction_limit',
        'features',
        'is_active',
        'is_default',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price_amount' => 'decimal:2',
            'billing_interval' => BillingInterval::class,
            'trial_days' => 'integer',
            'staff_limit' => 'integer',
            'member_limit' => 'integer',
            'program_limit' => 'integer',
            'monthly_transaction_limit' => 'integer',
            'features' => 'array',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(BusinessSubscription::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @return list<string>
     */
    public function featureValues(): array
    {
        return array_values(array_filter(
            array_map('strval', (array) $this->features),
            static fn (string $feature): bool => in_array($feature, PlanFeature::values(), true),
        ));
    }

    public function hasFeature(PlanFeature|string $feature): bool
    {
        $value = $feature instanceof PlanFeature ? $feature->value : $feature;

        return in_array($value, $this->featureValues(), true);
    }

    public function limitFor(UsageMetric $metric): ?int
    {
        $limit = match ($metric) {
            UsageMetric::Staff => $this->staff_limit,
            UsageMetric::Member => $this->member_limit,
            UsageMetric::Program => $this->program_limit,
            UsageMetric::Transaction => $this->monthly_transaction_limit,
        };

        return $limit === null ? null : (int) $limit;
    }

    public function priceLabel(): string
    {
        if ((float) $this->price_amount <= 0) {
            return 'Gratis';
        }

        return $this->currency.' '.number_format((float) $this->price_amount, 0, ',', '.');
    }
}
