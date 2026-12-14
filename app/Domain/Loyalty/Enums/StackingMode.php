<?php

namespace App\Domain\Loyalty\Enums;

enum StackingMode: string
{
    case HighestOnly = 'highest_only';
    case Sum = 'sum';
    case Priority = 'priority';

    public function label(): string
    {
        return match ($this) {
            self::HighestOnly => 'Ambil stamp terbanyak',
            self::Sum => 'Jumlahkan semua rule',
            self::Priority => 'Pakai rule prioritas tertinggi',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::HighestOnly => 'Hanya rule dengan hasil stamp terbesar yang dipakai.',
            self::Sum => 'Semua rule yang cocok dijumlahkan, lalu dibatasi cap program.',
            self::Priority => 'Hanya rule dengan angka prioritas terkecil yang dipakai.',
        };
    }
}
