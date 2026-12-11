<?php

namespace App\Domain\Membership\Enums;

enum MembershipStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu',
            self::Active => 'Aktif',
            self::Suspended => 'Ditangguhkan',
            self::Expired => 'Kedaluwarsa',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function isActive(): bool
    {
        return $this === self::Active;
    }

    /**
     * Membership transitions are intentionally narrow so a cancelled member
     * cannot silently reappear and history stays meaningful.
     */
    public function canTransitionTo(self $target): bool
    {
        if ($this === $target) {
            return true;
        }

        return match ($this) {
            self::Pending => in_array($target, [self::Active, self::Cancelled], true),
            self::Active => in_array($target, [self::Suspended, self::Expired, self::Cancelled], true),
            self::Suspended => in_array($target, [self::Active, self::Cancelled], true),
            self::Expired => in_array($target, [self::Active, self::Cancelled], true),
            self::Cancelled => false,
        };
    }

    public function requiresReason(): bool
    {
        return in_array($this, [self::Suspended, self::Expired, self::Cancelled], true);
    }
}
