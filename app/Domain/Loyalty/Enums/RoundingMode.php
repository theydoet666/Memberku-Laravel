<?php

namespace App\Domain\Loyalty\Enums;

enum RoundingMode: string
{
    case Floor = 'floor';
    case Round = 'round';
    case Ceil = 'ceil';

    public function label(): string
    {
        return match ($this) {
            self::Floor => 'Bulatkan ke bawah',
            self::Round => 'Bulatkan terdekat',
            self::Ceil => 'Bulatkan ke atas',
        };
    }

    public function apply(float $value): int
    {
        return match ($this) {
            self::Floor => (int) floor($value),
            self::Round => (int) round($value, 0, PHP_ROUND_HALF_UP),
            self::Ceil => (int) ceil($value),
        };
    }
}
