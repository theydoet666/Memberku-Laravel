<?php

namespace App\Domain\Transactions\Exceptions;

use RuntimeException;

/**
 * Raised when a reversal cannot be applied because some stamps were already
 * consumed by a redemption or manual adjustment. The transaction is left
 * unchanged so staff can resolve the shortfall explicitly.
 */
class ReversalRequiresReviewException extends RuntimeException
{
    public function __construct(
        public readonly int $shortfallStamps,
        string $message = '',
    ) {
        parent::__construct($message !== ''
            ? $message
            : "Reversal membutuhkan review: {$shortfallStamps} stamp sudah dipakai.");
    }
}
