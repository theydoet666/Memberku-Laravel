<?php

namespace App\Domain\Platform\Enums;

enum UsageMetric: string
{
    case Staff = 'staff';
    case Member = 'member';
    case Program = 'program';
    case Transaction = 'transaction';

    public function label(): string
    {
        return match ($this) {
            self::Staff => 'Staff',
            self::Member => 'Member',
            self::Program => 'Program loyalitas',
            self::Transaction => 'Transaksi periode ini',
        };
    }
}
