<?php

namespace App\Domain\Loyalty\Stamps;

use Carbon\CarbonImmutable;

/**
 * Server-side input for stamp evaluation. The client never submits a stamp
 * amount; it only submits the transaction amount, items, and timestamp.
 */
final readonly class StampContext
{
    /**
     * @param  list<StampItem>  $items
     */
    public function __construct(
        public string $amount,
        public array $items = [],
        public ?CarbonImmutable $occurredAt = null,
    ) {}

    public function occurredAt(): CarbonImmutable
    {
        return $this->occurredAt ?? CarbonImmutable::now();
    }

    /**
     * Amounts are compared at the database scale (two decimals).
     */
    public function normalizedAmount(): string
    {
        return bcadd($this->amount === '' ? '0' : $this->amount, '0', 2);
    }
}
