<?php

namespace App\Domain\Platform\Enums;

enum SubscriptionStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    case PastDue = 'past_due';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Trial => 'Masa percobaan',
            self::Active => 'Aktif',
            self::PastDue => 'Menunggu pembayaran',
            self::Suspended => 'Ditangguhkan',
            self::Cancelled => 'Dibatalkan',
            self::Expired => 'Kedaluwarsa',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Trial => 'Semua fitur paket dapat dipakai sampai masa percobaan berakhir.',
            self::Active => 'Langganan aktif dan operasional tenant dapat digunakan.',
            self::PastDue => 'Masa tenggang berjalan. Segera selesaikan pembayaran atau hubungi platform.',
            self::Suspended => 'Akses operasional diblokir sampai langganan diaktifkan kembali.',
            self::Cancelled => 'Langganan dibatalkan. Data tetap disimpan sesuai kebijakan retensi.',
            self::Expired => 'Langganan berakhir. Perpanjang untuk membuka kembali akses operasional.',
        };
    }

    /**
     * Trial, active, and past-due subscriptions may use operational tenant
     * pages. Past due keeps a grace window; suspended and terminal states do not.
     */
    public function allowsAccess(): bool
    {
        return in_array($this, [self::Trial, self::Active, self::PastDue], true);
    }

    public function isTrial(): bool
    {
        return $this === self::Trial;
    }

    public function isActive(): bool
    {
        return $this === self::Active;
    }

    public function isPastDue(): bool
    {
        return $this === self::PastDue;
    }

    public function isSuspended(): bool
    {
        return $this === self::Suspended;
    }

    public function canTransitionTo(self $target): bool
    {
        if ($this === $target) {
            return true;
        }

        return match ($this) {
            self::Trial => in_array($target, [self::Active, self::PastDue, self::Suspended, self::Cancelled, self::Expired], true),
            self::Active => in_array($target, [self::PastDue, self::Suspended, self::Cancelled, self::Expired], true),
            self::PastDue => in_array($target, [self::Active, self::Suspended, self::Cancelled, self::Expired], true),
            self::Suspended => in_array($target, [self::Active, self::Cancelled, self::Expired], true),
            self::Cancelled => $target === self::Expired,
            self::Expired => $target === self::Active,
        };
    }

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $status): bool => $status !== $this && $this->canTransitionTo($status),
        ));
    }
}
