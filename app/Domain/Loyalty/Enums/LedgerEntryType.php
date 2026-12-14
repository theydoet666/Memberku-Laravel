<?php

namespace App\Domain\Loyalty\Enums;

enum LedgerEntryType: string
{
    case Earn = 'earn';
    case Redeem = 'redeem';
    case Expire = 'expire';
    case Adjustment = 'adjustment';
    case Reversal = 'reversal';
    case Reset = 'reset';

    public function label(): string
    {
        return match ($this) {
            self::Earn => 'Perolehan stamp',
            self::Redeem => 'Penukaran reward',
            self::Expire => 'Stamp kedaluwarsa',
            self::Adjustment => 'Penyesuaian manual',
            self::Reversal => 'Pembalikan',
            self::Reset => 'Reset siklus',
        };
    }

    public function increasesBalance(): bool
    {
        return in_array($this, [self::Earn, self::Adjustment, self::Reset], true);
    }
}
