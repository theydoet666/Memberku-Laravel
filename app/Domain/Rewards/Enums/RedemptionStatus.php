<?php

namespace App\Domain\Rewards\Enums;

enum RedemptionStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Fulfilled = 'fulfilled';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu konfirmasi',
            self::Confirmed => 'Terkonfirmasi',
            self::Fulfilled => 'Sudah diserahkan',
            self::Cancelled => 'Dibatalkan',
            self::Expired => 'Kedaluwarsa',
        };
    }

    /**
     * Pending and confirmed/finished redemptions occupy the per-member quota.
     */
    public function holdsMemberQuota(): bool
    {
        return in_array($this, [self::Pending, self::Confirmed, self::Fulfilled], true);
    }

    /**
     * Stock is deducted only once a redemption is confirmed.
     */
    public function consumesStock(): bool
    {
        return in_array($this, [self::Confirmed, self::Fulfilled], true);
    }

    /**
     * Stamps are charged only once a redemption is confirmed.
     */
    public function chargesStamps(): bool
    {
        return in_array($this, [self::Confirmed, self::Fulfilled], true);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Fulfilled, self::Cancelled, self::Expired], true);
    }

    public function canBeConfirmed(): bool
    {
        return $this === self::Pending;
    }

    public function canBeFulfilled(): bool
    {
        return $this === self::Confirmed;
    }

    public function canBeCancelled(): bool
    {
        return in_array($this, [self::Pending, self::Confirmed], true);
    }
}
