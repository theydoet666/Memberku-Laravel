<?php

namespace App\Domain\Loyalty;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Models\StampLedger;
use Illuminate\Support\Facades\DB;

class StampExpiryService
{
    public function __construct(
        private StampWalletService $wallets,
        private ActivityLogger $logger,
    ) {}

    /**
     * Expire every earn lot whose expires_at has passed. One expire ledger is
     * written per lot, keyed by the earn ledger id, so repeated runs are safe.
     */
    public function expireDue(): int
    {
        $expired = 0;

        StampLedger::query()
            ->where('entry_type', LedgerEntryType::Earn->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($ledgers) use (&$expired): void {
                foreach ($ledgers as $ledger) {
                    DB::transaction(function () use ($ledger, &$expired): void {
                        $locked = StampLedger::query()
                            ->whereKey($ledger->getKey())
                            ->lockForUpdate()
                            ->first();

                        if ($locked === null
                            || $locked->entry_type !== LedgerEntryType::Earn
                            || $locked->expires_at === null
                            || $locked->expires_at->isFuture()) {
                            return;
                        }

                        $remaining = $locked->remainingStamps();

                        if ($remaining <= 0) {
                            return;
                        }

                        $idempotencyKey = 'expire:'.$locked->getKey();

                        $existing = StampLedger::query()
                            ->where('business_id', $locked->business_id)
                            ->where('idempotency_key', $idempotencyKey)
                            ->exists();

                        if ($existing) {
                            return;
                        }

                        $wallet = $locked->wallet()->firstOrFail();

                        $expire = $this->wallets->post(
                            $wallet,
                            LedgerEntryType::Expire,
                            -$remaining,
                            [
                                'idempotency_key' => $idempotencyKey,
                                'source_type' => StampLedger::class,
                                'source_id' => $locked->getKey(),
                                'reason' => 'Stamp kedaluwarsa otomatis.',
                            ],
                        );

                        $this->wallets->consumeLot($wallet, $locked, $remaining, $expire);

                        $this->logger->log('loyalty.stamps_expired', null, $wallet->business, $expire, [
                            'wallet_id' => $wallet->getKey(),
                            'earn_ledger_id' => $locked->getKey(),
                            'stamps' => $remaining,
                        ]);

                        $expired++;
                    });
                }
            });

        return $expired;
    }
}
