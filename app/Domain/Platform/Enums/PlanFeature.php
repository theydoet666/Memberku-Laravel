<?php

namespace App\Domain\Platform\Enums;

enum PlanFeature: string
{
    case Loyalty = 'loyalty';
    case Rewards = 'rewards';
    case Reports = 'reports';
    case Audit = 'audit';
    case Import = 'import';
    case Export = 'export';

    public function label(): string
    {
        return match ($this) {
            self::Loyalty => 'Program loyalitas',
            self::Rewards => 'Reward & penukaran',
            self::Reports => 'Laporan',
            self::Audit => 'Audit log',
            self::Import => 'Import member',
            self::Export => 'Export laporan',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $feature): string => $feature->value, self::cases());
    }
}
