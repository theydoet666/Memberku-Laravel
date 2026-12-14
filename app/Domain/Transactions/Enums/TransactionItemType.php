<?php

namespace App\Domain\Transactions\Enums;

enum TransactionItemType: string
{
    case Product = 'product';
    case Service = 'service';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Product => 'Produk',
            self::Service => 'Layanan',
            self::Other => 'Lainnya',
        };
    }
}
