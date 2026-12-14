<?php

namespace App\Domain\Loyalty\Enums;

enum AccumulationMode: string
{
    case ResetOnReward = 'reset_on_reward';
    case DeductCost = 'deduct_cost';

    public function label(): string
    {
        return match ($this) {
            self::ResetOnReward => 'Reset saat reward ditukar',
            self::DeductCost => 'Potong sesuai biaya reward',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ResetOnReward => 'Siklus stamp dimulai ulang setelah reward ditukar.',
            self::DeductCost => 'Stamp dikurangi sebesar biaya reward, sisa stamp tetap tersimpan.',
        };
    }
}
