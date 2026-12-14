<?php

namespace App\Domain\Loyalty\Stamps;

/**
 * One line item of a transaction. Phase 05 only uses it in previews and unit
 * tests; Phase 06 will map `transaction_items` rows into this value object.
 */
final readonly class StampItem
{
    public function __construct(
        public ?string $code,
        public string $name,
        public string $quantity = '1',
        public string $lineTotal = '0',
    ) {}

    public function normalizedCode(): string
    {
        return mb_strtolower(trim((string) $this->code));
    }

    public function normalizedName(): string
    {
        return mb_strtolower(trim($this->name));
    }

    public function normalizedQuantity(): float
    {
        return max(0.0, (float) $this->quantity);
    }
}
