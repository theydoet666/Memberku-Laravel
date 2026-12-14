<?php

namespace App\Domain\Reporting\Enums;

enum ReportExportType: string
{
    case Members = 'members';
    case Transactions = 'transactions';
    case Redemptions = 'redemptions';
    case StampLedgers = 'stamp_ledgers';

    public function label(): string
    {
        return match ($this) {
            self::Members => 'Daftar Member',
            self::Transactions => 'Transaksi',
            self::Redemptions => 'Penukaran Reward',
            self::StampLedgers => 'Ledger Stamp',
        };
    }
}
