<?php

namespace App\Domain\Loyalty\Enums;

enum RuleType: string
{
    case PerTransaction = 'per_transaction';
    case AmountThreshold = 'amount_threshold';
    case ItemBased = 'item_based';

    public function label(): string
    {
        return match ($this) {
            self::PerTransaction => 'Per transaksi',
            self::AmountThreshold => 'Kelipatan nominal',
            self::ItemBased => 'Produk/layanan tertentu',
        };
    }

    public function requiresAmountStep(): bool
    {
        return $this === self::AmountThreshold;
    }

    public function requiresItemList(): bool
    {
        return $this === self::ItemBased;
    }
}
