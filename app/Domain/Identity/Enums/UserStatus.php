<?php

namespace App\Domain\Identity\Enums;

enum UserStatus: string
{
    case Active = 'active';
    case Pending = 'pending';
    case Blocked = 'blocked';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::Pending => 'Menunggu verifikasi',
            self::Blocked => 'Diblokir',
        };
    }
}
