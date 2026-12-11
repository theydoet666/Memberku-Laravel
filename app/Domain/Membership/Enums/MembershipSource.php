<?php

namespace App\Domain\Membership\Enums;

enum MembershipSource: string
{
    case SelfSignup = 'self_signup';
    case Staff = 'staff';
    case Import = 'import';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::SelfSignup => 'Daftar sendiri',
            self::Staff => 'Didaftarkan staff',
            self::Import => 'Import',
            self::Admin => 'Admin',
        };
    }
}
