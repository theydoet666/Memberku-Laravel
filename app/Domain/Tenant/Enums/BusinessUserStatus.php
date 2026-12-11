<?php

namespace App\Domain\Tenant\Enums;

enum BusinessUserStatus: string
{
    case Invited = 'invited';
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Invited => 'Diundang',
            self::Active => 'Aktif',
            self::Inactive => 'Nonaktif',
        };
    }
}
