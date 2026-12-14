<?php

namespace App\Domain\Rewards\Enums;

enum RewardStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Inactive = 'inactive';
    case Ended = 'ended';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Active => 'Aktif',
            self::Inactive => 'Nonaktif',
            self::Ended => 'Berakhir',
        };
    }

    public function isActive(): bool
    {
        return $this === self::Active;
    }

    public function isDraft(): bool
    {
        return $this === self::Draft;
    }

    public function isTerminal(): bool
    {
        return $this === self::Ended;
    }

    /**
     * Ended rewards are terminal so historical redemptions keep a stable
     * reference.
     */
    public function canTransitionTo(self $target): bool
    {
        if ($this === $target) {
            return true;
        }

        return match ($this) {
            self::Draft => $target === self::Active,
            self::Active => in_array($target, [self::Inactive, self::Ended], true),
            self::Inactive => in_array($target, [self::Active, self::Ended], true),
            self::Ended => false,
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
