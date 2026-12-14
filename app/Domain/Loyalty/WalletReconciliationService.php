<?php

namespace App\Domain\Loyalty;

use App\Domain\Audit\ActivityLogger;
use App\Models\Business;
use App\Models\LoyaltyWallet;
use App\Models\StampLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class WalletReconciliationService
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * @return list<array{wallet_id: int, business_id: int, stored: int, expected: int, difference: int}>
     */
    public function inspect(): array
    {
        return $this->inspectQuery(LoyaltyWallet::query());
    }

    /**
     * @return list<array{wallet_id: int, business_id: int, stored: int, expected: int, difference: int}>
     */
    public function inspectForBusiness(Business $business): array
    {
        return $this->inspectQuery(
            LoyaltyWallet::query()->where('business_id', $business->getKey()),
        );
    }

    /**
     * @param  Builder<LoyaltyWallet>  $query
     * @return list<array{wallet_id: int, business_id: int, stored: int, expected: int, difference: int}>
     */
    private function inspectQuery(Builder $query): array
    {
        $mismatches = [];

        $query
            ->orderBy('id')
            ->chunkById(200, function ($wallets) use (&$mismatches): void {
                foreach ($wallets as $wallet) {
                    $expected = $this->expectedBalance($wallet);

                    if ($expected !== (int) $wallet->balance_stamps) {
                        $mismatches[] = [
                            'wallet_id' => (int) $wallet->getKey(),
                            'business_id' => (int) $wallet->business_id,
                            'stored' => (int) $wallet->balance_stamps,
                            'expected' => $expected,
                            'difference' => (int) $wallet->balance_stamps - $expected,
                        ];
                    }
                }
            });

        return $mismatches;
    }

    public function fix(): int
    {
        $fixed = 0;

        foreach ($this->inspect() as $mismatch) {
            DB::transaction(function () use ($mismatch, &$fixed): void {
                $wallet = LoyaltyWallet::query()
                    ->whereKey($mismatch['wallet_id'])
                    ->lockForUpdate()
                    ->first();

                if ($wallet === null) {
                    return;
                }

                $expected = $this->expectedBalance($wallet);

                if ($expected === (int) $wallet->balance_stamps) {
                    return;
                }

                $stored = (int) $wallet->balance_stamps;

                $wallet->forceFill(['balance_stamps' => $expected])->save();

                $this->logger->log('loyalty.wallet_reconciled', null, $wallet->business, $wallet, [
                    'stored' => $stored,
                    'expected' => $expected,
                ]);

                $fixed++;
            });
        }

        return $fixed;
    }

    public function expectedBalance(LoyaltyWallet $wallet): int
    {
        return (int) StampLedger::query()
            ->where('loyalty_wallet_id', $wallet->getKey())
            ->sum('stamps_delta');
    }
}
