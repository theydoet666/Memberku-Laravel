<?php

namespace App\Domain\Loyalty;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Notifications\NotificationService;
use App\Models\LoyaltyWallet;
use App\Models\StampLedger;
use Illuminate\Support\Facades\DB;

class StampExpiryService
{
    public function __construct(
        private StampWalletService $wallets,
        private ActivityLogger $logger,
        private NotificationService $notifications,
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
                    if ($this->expireLot($ledger->getKey())) {
                        $expired++;
                    }
                }
            });

        return $expired;
    }

    /**
     * Expire the due lots of a single wallet. Used before spending stamps so a
     * redemption never draws from a lot that already passed its expiry.
     */
    public function expireDueForWallet(LoyaltyWallet $wallet): int
    {
        $expired = 0;

        StampLedger::query()
            ->where('loyalty_wallet_id', $wallet->getKey())
            ->where('entry_type', LedgerEntryType::Earn->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $ledgerId) use (&$expired): void {
                if ($this->expireLot($ledgerId)) {
                    $expired++;
                }
            });

        return $expired;
    }

    private function expireLot(int $ledgerId): bool
    {
        return DB::transaction(function () use ($ledgerId): bool {
            $locked = StampLedger::query()
                ->whereKey($ledgerId)
                ->lockForUpdate()
                ->first();

            if ($locked === null
                || $locked->entry_type !== LedgerEntryType::Earn
                || $locked->expires_at === null
                || $locked->expires_at->isFuture()) {
                return false;
            }

            $remaining = $locked->remainingStamps();

            if ($remaining <= 0) {
                return false;
            }

            $idempotencyKey = 'expire:'.$locked->getKey();

            $existing = StampLedger::query()
                ->where('business_id', $locked->business_id)
                ->where('idempotency_key', $idempotencyKey)
                ->exists();

            if ($existing) {
                return false;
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

            $this->notifyStampsExpired($wallet, $remaining);

            return true;
        });
    }

    private function notifyStampsExpired(LoyaltyWallet $wallet, int $stamps): void
    {
        $customer = $wallet->membership?->customer;

        if ($customer === null) {
            return;
        }

        $business = $wallet->business;

        $this->notifications->dispatch(
            $customer,
            NotificationType::StampsExpired,
            'Stamp kedaluwarsa',
            $stamps.' stamp Anda di '.($business->name ?? 'usaha').' telah kedaluwarsa.',
            $business,
            ['stamps' => $stamps],
        );
    }
}
