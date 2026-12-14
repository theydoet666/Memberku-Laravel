<?php

namespace App\Domain\Loyalty;

use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Loyalty\Enums\WalletStatus;
use App\Models\Business;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyWallet;
use App\Models\Membership;
use App\Models\StampLedger;
use App\Models\StampLotConsumption;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class StampWalletService
{
    public function walletFor(
        Business $business,
        Membership $membership,
        LoyaltyProgram $program,
        int $cycle = 1,
    ): LoyaltyWallet {
        if ((int) $membership->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'membership' => 'Membership bukan milik usaha ini.',
            ]);
        }

        $attributes = [
            'business_id' => $business->getKey(),
            'membership_id' => $membership->getKey(),
            'loyalty_program_id' => $program->getKey(),
            'cycle_number' => $cycle,
        ];

        $wallet = LoyaltyWallet::query()
            ->where($attributes)
            ->lockForUpdate()
            ->first();

        if ($wallet !== null) {
            return $wallet;
        }

        try {
            $wallet = LoyaltyWallet::create([
                ...$attributes,
                'balance_stamps' => 0,
                'lifetime_earned' => 0,
                'lifetime_redeemed' => 0,
                'status' => WalletStatus::Active->value,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            $wallet = LoyaltyWallet::query()
                ->where($attributes)
                ->lockForUpdate()
                ->firstOrFail();
        }

        return $wallet;
    }

    /**
     * @param  array{
     *     idempotency_key?: string|null,
     *     transaction_id?: int|null,
     *     redemption_id?: int|null,
     *     source_type?: string|null,
     *     source_id?: int|null,
     *     rule_snapshot?: array<string, mixed>|null,
     *     reason?: string|null,
     *     expires_at?: CarbonInterface|null,
     *     actor?: User|null,
     *     posted_at?: CarbonInterface|null
     * }  $context
     */
    public function post(
        LoyaltyWallet $wallet,
        LedgerEntryType $type,
        int $delta,
        array $context = [],
    ): StampLedger {
        if ($delta === 0) {
            throw ValidationException::withMessages([
                'stamps' => 'Perubahan stamp tidak boleh nol.',
            ]);
        }

        $locked = LoyaltyWallet::query()
            ->whereKey($wallet->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        if (! $locked->isActive()) {
            throw ValidationException::withMessages([
                'wallet' => 'Wallet stamp sudah ditutup.',
            ]);
        }

        $idempotencyKey = $context['idempotency_key'] ?? null;

        if ($idempotencyKey !== null) {
            $existing = StampLedger::query()
                ->where('business_id', $locked->business_id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                if ((int) $existing->loyalty_wallet_id !== (int) $locked->getKey()
                    || $existing->entry_type !== $type
                    || (int) $existing->stamps_delta !== $delta) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Idempotency key ledger sudah dipakai untuk entri berbeda.',
                    ]);
                }

                return $existing;
            }
        }

        $newBalance = (int) $locked->balance_stamps + $delta;

        if ($newBalance < 0) {
            throw ValidationException::withMessages([
                'stamps' => 'Saldo stamp tidak boleh negatif.',
            ]);
        }

        $postedAt = $context['posted_at'] ?? now();

        $ledger = StampLedger::create([
            'business_id' => $locked->business_id,
            'loyalty_wallet_id' => $locked->getKey(),
            'membership_id' => $locked->membership_id,
            'loyalty_program_id' => $locked->loyalty_program_id,
            'transaction_id' => $context['transaction_id'] ?? null,
            'redemption_id' => $context['redemption_id'] ?? null,
            'entry_type' => $type->value,
            'stamps_delta' => $delta,
            'balance_after' => $newBalance,
            'source_type' => $context['source_type'] ?? null,
            'source_id' => $context['source_id'] ?? null,
            'idempotency_key' => $idempotencyKey,
            'rule_snapshot' => $context['rule_snapshot'] ?? null,
            'reason' => $context['reason'] ?? null,
            'expires_at' => $context['expires_at'] ?? null,
            'actor_user_id' => ($context['actor'] ?? null)?->getKey(),
            'posted_at' => $postedAt,
            'created_at' => $postedAt,
        ]);

        $updates = ['balance_stamps' => $newBalance];

        if ($type === LedgerEntryType::Earn) {
            $updates['lifetime_earned'] = (int) $locked->lifetime_earned + $delta;
        }

        if ($type === LedgerEntryType::Reversal) {
            if (($context['redemption_id'] ?? null) !== null) {
                // Cancelling a redemption returns stamps that were never
                // removed from lifetime_earned, so restore lifetime_redeemed.
                $updates['lifetime_redeemed'] = max(0, (int) $locked->lifetime_redeemed - abs($delta));
            } else {
                $updates['lifetime_earned'] = max(0, (int) $locked->lifetime_earned - abs($delta));
            }
        }

        if ($type === LedgerEntryType::Redeem || $type === LedgerEntryType::Reset) {
            $updates['lifetime_redeemed'] = (int) $locked->lifetime_redeemed + abs($delta);
        }

        $locked->forceFill($updates)->save();

        return $ledger;
    }

    /**
     * Consume the oldest available earn lots (FIFO).
     *
     * @return int stamps actually consumed
     */
    public function consumeLots(
        LoyaltyWallet $wallet,
        int $stamps,
        StampLedger $consumption,
        bool $onlyUnexpired = true,
        ?CarbonInterface $asOf = null,
    ): int {
        if ($stamps <= 0) {
            return 0;
        }

        $remaining = $stamps;

        foreach ($this->availableLots($wallet, $onlyUnexpired, $asOf) as $lot) {
            if ($remaining <= 0) {
                break;
            }

            $taken = $this->consumeLot($wallet, $lot, $remaining, $consumption);

            $remaining -= $taken;
        }

        return $stamps - $remaining;
    }

    public function consumeLot(
        LoyaltyWallet $wallet,
        StampLedger $lot,
        int $stamps,
        StampLedger $consumption,
        ?CarbonInterface $at = null,
    ): int {
        if ($stamps <= 0) {
            return 0;
        }

        $lockedLot = StampLedger::query()
            ->whereKey($lot->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        if ((int) $lockedLot->loyalty_wallet_id !== (int) $wallet->getKey()) {
            throw ValidationException::withMessages([
                'lot' => 'Lot stamp bukan milik wallet ini.',
            ]);
        }

        $remaining = $lockedLot->remainingStamps();
        $taken = min($remaining, $stamps);

        if ($taken <= 0) {
            return 0;
        }

        StampLotConsumption::create([
            'business_id' => $wallet->business_id,
            'loyalty_wallet_id' => $wallet->getKey(),
            'earn_ledger_id' => $lockedLot->getKey(),
            'consumption_ledger_id' => $consumption->getKey(),
            'consumed_stamps' => $taken,
            'consumed_at' => $at ?? now(),
        ]);

        return $taken;
    }

    /**
     * @return Collection<int, StampLedger>
     */
    public function availableLots(
        LoyaltyWallet $wallet,
        bool $onlyUnexpired = true,
        ?CarbonInterface $asOf = null,
    ): Collection {
        $moment = $asOf ?? now();

        return StampLedger::query()
            ->where('loyalty_wallet_id', $wallet->getKey())
            ->whereIn('entry_type', [
                LedgerEntryType::Earn->value,
                LedgerEntryType::Adjustment->value,
            ])
            ->where('stamps_delta', '>', 0)
            ->when($onlyUnexpired, function ($query) use ($moment): void {
                $query->where(function ($query) use ($moment): void {
                    $query->whereNull('expires_at')
                        ->orWhere('expires_at', '>', $moment);
                });
            })
            ->withSum('consumptions', 'consumed_stamps')
            ->orderBy('posted_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (StampLedger $ledger): bool => $ledger->remainingStamps() > 0)
            ->values();
    }

    /**
     * @return array<string, int>
     */
    public function balancesForMembership(Business $business, Membership $membership): array
    {
        return LoyaltyWallet::query()
            ->where('business_id', $business->getKey())
            ->where('membership_id', $membership->getKey())
            ->active()
            ->orderBy('loyalty_program_id')
            ->get()
            ->mapWithKeys(fn (LoyaltyWallet $wallet): array => [
                (string) $wallet->loyalty_program_id => (int) $wallet->balance_stamps,
            ])
            ->all();
    }
}
