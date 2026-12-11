<?php

namespace App\Domain\Identity\Enums;

enum PlatformRole: string
{
    case SuperAdmin = 'super_admin';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
        };
    }
}
