<?php

namespace App\Domain\Loyalty\Enums;

enum ProgramStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Paused = 'paused';
    case Ended = 'ended';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Active => 'Aktif',
            self::Paused => 'Dijeda',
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
     * Program lifecycle is intentionally narrow: an ended program can never be
     * reopened, so historical transactions keep a stable reference.
     */
    public function canTransitionTo(self $target): bool
    {
        if ($this === $target) {
            return true;
        }

        return match ($this) {
            self::Draft => $target === self::Active,
            self::Active => in_array($target, [self::Paused, self::Ended], true),
            self::Paused => in_array($target, [self::Active, self::Ended], true),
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
