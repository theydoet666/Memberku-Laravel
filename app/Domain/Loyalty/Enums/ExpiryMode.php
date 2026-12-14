<?php

namespace App\Domain\Loyalty\Enums;

enum ExpiryMode: string
{
    case Never = 'never';
    case DaysAfterEarned = 'days_after_earned';
    case FixedDate = 'fixed_date';

    public function label(): string
    {
        return match ($this) {
            self::Never => 'Tidak kedaluwarsa',
            self::DaysAfterEarned => 'Kedaluwarsa setelah sejumlah hari',
            self::FixedDate => 'Kedaluwarsa pada tanggal tertentu',
        };
    }

    public function requiresDays(): bool
    {
        return $this === self::DaysAfterEarned;
    }

    public function requiresDate(): bool
    {
        return $this === self::FixedDate;
    }
}
