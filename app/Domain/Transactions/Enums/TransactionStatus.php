<?php

namespace App\Domain\Transactions\Enums;

enum TransactionStatus: string
{
    case Draft = 'draft';
    case Completed = 'completed';
    case Voided = 'voided';
    case Refunded = 'refunded';
    case PartiallyRefunded = 'partially_refunded';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Completed => 'Selesai',
            self::Voided => 'Dibatalkan',
            self::Refunded => 'Direfund',
            self::PartiallyRefunded => 'Refund sebagian',
        };
    }

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Completed],
            self::Completed => [self::Voided, self::Refunded, self::PartiallyRefunded],
            self::PartiallyRefunded => [self::PartiallyRefunded, self::Refunded],
            self::Voided, self::Refunded => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function grantsStamps(): bool
    {
        return $this === self::Completed;
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Voided, self::Refunded], true);
    }
}
