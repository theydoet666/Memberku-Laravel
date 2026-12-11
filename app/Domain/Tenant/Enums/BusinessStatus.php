<?php

namespace App\Domain\Tenant\Enums;

enum BusinessStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu aktifasi',
            self::Active => 'Aktif',
            self::Suspended => 'Ditangguhkan',
            self::Archived => 'Diarsipkan',
        };
    }
}
