<?php

namespace App\Domain\Rewards;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Loyalty\Enums\AccumulationMode;
use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Loyalty\Enums\WalletStatus;
use App\Domain\Loyalty\StampExpiryService;
use App\Domain\Loyalty\StampWalletService;
use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Notifications\NotificationService;
use App\Domain\Rewards\Enums\RedemptionStatus;
use App\Domain\Transactions\IdempotencyService;
use App\Models\Business;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyWallet;
use App\Models\Membership;
use App\Models\RedemptionToken;
use App\Models\RewardRedemption;
use App\Models\StampLedger;
use App\Models\StampLotConsumption;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RedemptionService
{
    public const TOKEN_TTL_MINUTES = 2;

    public function __construct(
        private ActivityLogger $logger,
        private StampWalletService $wallets,
        private StampExpiryService $expiry,
        private IdempotencyService $idempotency,
        private NotificationService $notifications,
    ) {}

    /**
     * Eligibility snapshot used by staff and customer screens.
     *
     * @return array{
     *     eligible: bool,
     *     reasons: list<string>,
     *     balance: int,
     *     stamp_cost: int,
     *     mode: AccumulationMode,
     *     stamps_to_charge: int,
     *     remaining_stock: int|null,
     *     remaining_quota: int|null
     * }
     */
    public function eligibility(
        Business $business,
        Membership $membership,
        LoyaltyReward $reward,
        ?int $ignoreRedemptionId = null,
        ?CarbonInterface $asOf = null,
    ): array {
        $asOf ??= now();
        $reasons = [];

        if ((int) $membership->business_id !== (int) $business->getKey()) {
            $reasons[] = 'Membership bukan milik usaha ini.';
        }

        if ((int) $reward->business_id !== (int) $business->getKey()) {
            $reasons[] = 'Reward bukan milik usaha ini.';
        }

        $program = $reward->program;

        if ($program === null || (int) $program->business_id !== (int) $business->getKey()) {
            $reasons[] = 'Program loyalitas reward tidak valid.';
        }

        if (! $membership->isActive()) {
            $reasons[] = 'Membership tidak aktif.';
        }

        if ($membership->hasExpired()) {
            $reasons[] = 'Membership sudah kedaluwarsa.';
        }

        if (! $reward->isActive()) {
            $reasons[] = 'Reward belum aktif.';
        }

        if (! $reward->isWithinPeriod($asOf)) {
            $reasons[] = 'Reward berada di luar periode penukaran.';
        }

        if ($program !== null) {
            if (! $program->isActive()) {
                $reasons[] = 'Program loyalitas tidak aktif.';
            }

            if (! $program->isWithinPeriod($asOf)) {
                $reasons[] = 'Program loyalitas berada di luar periode.';
            }
        }

        if ($reward->isSoldOut()) {
            $reasons[] = 'Stok reward sudah habis.';
        }

        $remainingQuota = $reward->remainingQuotaFor((int) $membership->getKey(), $ignoreRedemptionId);

        if ($remainingQuota !== null && $remainingQuota <= 0) {
            $reasons[] = 'Batas penukaran untuk member ini sudah tercapai.';
        }

        $wallet = $this->walletQuery($reward, $membership);

        if ($wallet !== null && $wallet->status !== WalletStatus::Active) {
            $reasons[] = 'Wallet stamp sudah ditutup.';
        }

        $balance = $wallet !== null ? (int) $wallet->balance_stamps : 0;
        $mode = $reward->redemption_mode
            ?? $program?->accumulation_mode
            ?? AccumulationMode::DeductCost;
        $stampCost = (int) $reward->stamp_cost;
        $stampsToCharge = $mode === AccumulationMode::ResetOnReward
            ? $balance
            : $stampCost;

        if ($balance < $stampCost) {
            $reasons[] = 'Stamp tidak cukup. Butuh '.$stampCost.' stamp, saldo saat ini '.$balance.'.';
        }

        return [
            'eligible' => $reasons === [],
            'reasons' => $reasons,
            'balance' => $balance,
            'stamp_cost' => $stampCost,
            'mode' => $mode,
            'stamps_to_charge' => max(0, $stampsToCharge),
            'remaining_stock' => $reward->availableStock(),
            'remaining_quota' => $remainingQuota,
        ];
    }

    /**
     * Customer requests a QR redemption. The raw token is returned exactly once.
     *
     * @return array{redemption: RewardRedemption, raw_token: string|null}
     */
    public function request(
        Business $business,
        Membership $membership,
        LoyaltyReward $reward,
        User $actor,
        ?string $idempotencyKey = null,
        ?string $notes = null,
    ): array {
        $this->ensureBusinessIsActive($business);
        $this->ensureMembershipBelongsToBusiness($business, $membership);
        $this->ensureRewardBelongsToBusiness($business, $reward);

        if ((int) $membership->customer_id !== (int) $actor->getKey()) {
            throw ValidationException::withMessages([
                'membership' => 'Penukaran hanya dapat diminta oleh pemilik membership.',
            ]);
        }

        $key = $idempotencyKey ?? Str::uuid()->toString();

        try {
            return DB::transaction(function () use ($business, $membership, $reward, $actor, $key, $notes): array {
                $existing = RewardRedemption::query()
                    ->where('business_id', $business->getKey())
                    ->where('idempotency_key', $key)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    if ((int) $existing->membership_id !== (int) $membership->getKey()
                        || (int) $existing->loyalty_reward_id !== (int) $reward->getKey()) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'Idempotency key sudah dipakai untuk penukaran berbeda.',
                        ]);
                    }

                    return [
                        'redemption' => $existing->fresh(['reward', 'membership', 'token']),
                        'raw_token' => null,
                    ];
                }

                $lockedReward = LoyaltyReward::query()
                    ->whereKey($reward->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedMembership = Membership::query()
                    ->whereKey($membership->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $program = $lockedReward->program()->lockForUpdate()->firstOrFail();
                $lockedReward->setRelation('program', $program);

                $this->ensureEligible($business, $lockedMembership, $lockedReward);

                $pending = RewardRedemption::query()
                    ->where('business_id', $business->getKey())
                    ->where('membership_id', $lockedMembership->getKey())
                    ->where('loyalty_reward_id', $lockedReward->getKey())
                    ->where('status', RedemptionStatus::Pending->value)
                    ->lockForUpdate()
                    ->first();

                if ($pending) {
                    throw ValidationException::withMessages([
                        'reward' => 'Masih ada penukaran reward ini yang menunggu konfirmasi. '
                            .'Gunakan QR yang sudah diterbitkan atau batalkan terlebih dahulu.',
                    ]);
                }

                $wallet = $this->wallets->walletFor($business, $lockedMembership, $program);

                $redemption = RewardRedemption::create([
                    'business_id' => $business->getKey(),
                    'membership_id' => $lockedMembership->getKey(),
                    'loyalty_program_id' => $program->getKey(),
                    'loyalty_reward_id' => $lockedReward->getKey(),
                    'loyalty_wallet_id' => $wallet->getKey(),
                    'redemption_number' => $this->nextRedemptionNumber($business),
                    'stamps_charged' => 0,
                    'stamps_restored' => 0,
                    'mode_applied' => $lockedReward->redemption_mode?->value
                        ?? $program->accumulation_mode->value,
                    'status' => RedemptionStatus::Pending->value,
                    'requested_at' => now(),
                    'requested_by_user_id' => $actor->getKey(),
                    'idempotency_key' => $key,
                    'notes' => $notes,
                ]);

                $rawToken = $this->issueToken($redemption);

                $this->logger->log('redemption.requested', $actor, $business, $redemption, [
                    'redemption_id' => $redemption->getKey(),
                    'redemption_number' => $redemption->redemption_number,
                    'membership_id' => $lockedMembership->getKey(),
                    'reward_id' => $lockedReward->getKey(),
                ]);

                return [
                    'redemption' => $redemption->refresh()->load(['reward', 'membership', 'token']),
                    'raw_token' => $rawToken,
                ];
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = RewardRedemption::query()
                ->where('business_id', $business->getKey())
                ->where('idempotency_key', $key)
                ->firstOrFail();

            return [
                'redemption' => $existing->load(['reward', 'membership', 'token']),
                'raw_token' => null,
            ];
        }
    }

    public function staffRedeem(
        Business $business,
        Membership $membership,
        LoyaltyReward $reward,
        User $actor,
        ?string $idempotencyKey = null,
        ?string $notes = null,
    ): RewardRedemption {
        $this->authorizeRedeem($business, $actor);
        $this->ensureBusinessIsActive($business);
        $this->ensureMembershipBelongsToBusiness($business, $membership);
        $this->ensureRewardBelongsToBusiness($business, $reward);

        $key = $idempotencyKey ?? Str::uuid()->toString();

        return $this->idempotency->run(
            $business,
            $actor,
            'redemption.staff_redeem',
            $key,
            [
                'membership_id' => $membership->getKey(),
                'reward_id' => $reward->getKey(),
                'notes' => $notes,
            ],
            function () use ($business, $membership, $reward, $actor, $key, $notes): RewardRedemption {
                return DB::transaction(function () use ($business, $membership, $reward, $actor, $key, $notes): RewardRedemption {
                    $lockedReward = LoyaltyReward::query()
                        ->whereKey($reward->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    $lockedMembership = Membership::query()
                        ->whereKey($membership->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    $program = $lockedReward->program()->lockForUpdate()->firstOrFail();
                    $lockedReward->setRelation('program', $program);

                    $this->ensureEligible($business, $lockedMembership, $lockedReward);

                    $wallet = $this->wallets->walletFor($business, $lockedMembership, $program);
                    $mode = $lockedReward->redemption_mode ?? $program->accumulation_mode;

                    $redemption = RewardRedemption::create([
                        'business_id' => $business->getKey(),
                        'membership_id' => $lockedMembership->getKey(),
                        'loyalty_program_id' => $program->getKey(),
                        'loyalty_reward_id' => $lockedReward->getKey(),
                        'loyalty_wallet_id' => $wallet->getKey(),
                        'redemption_number' => $this->nextRedemptionNumber($business),
                        'stamps_charged' => 0,
                        'stamps_restored' => 0,
                        'mode_applied' => $mode->value,
                        'status' => RedemptionStatus::Pending->value,
                        'requested_at' => now(),
                        'requested_by_user_id' => $actor->getKey(),
                        'confirmed_by_user_id' => $actor->getKey(),
                        'idempotency_key' => $key,
                        'notes' => $notes,
                    ]);

                    $charged = $this->charge(
                        $business,
                        $lockedMembership,
                        $lockedReward,
                        $program,
                        $redemption,
                        $actor,
                    );

                    $this->consumeStock($lockedReward);

                    $redemption->forceFill([
                        'status' => RedemptionStatus::Confirmed->value,
                        'stamps_charged' => $charged,
                        'confirmed_at' => now(),
                    ])->save();

                    $this->logger->log('redemption.confirmed', $actor, $business, $redemption, [
                        'redemption_id' => $redemption->getKey(),
                        'redemption_number' => $redemption->redemption_number,
                        'membership_id' => $lockedMembership->getKey(),
                        'reward_id' => $lockedReward->getKey(),
                        'stamps_charged' => $charged,
                        'mode' => $mode->value,
                        'channel' => 'staff',
                    ]);

                    $customer = $lockedMembership->customer;

                    if ($customer !== null) {
                        $this->notifyRedemption(
                            NotificationType::RedemptionConfirmed,
                            $customer,
                            $business,
                            $redemption,
                            'Penukaran "'.$lockedReward->name.'" Anda telah dikonfirmasi. '.$charged.' stamp dipotong.',
                            ['stamps_charged' => $charged],
                        );
                    }

                    return $redemption->refresh()->load(['reward', 'membership', 'wallet']);
                });
            },
        );
    }

    public function confirmByToken(
        Business $business,
        string $rawToken,
        User $actor,
        ?string $idempotencyKey = null,
    ): RewardRedemption {
        $this->authorizeRedeem($business, $actor);
        $this->ensureBusinessIsActive($business);

        $rawToken = trim($rawToken);

        if ($rawToken === '' || mb_strlen($rawToken) > 200) {
            throw ValidationException::withMessages([
                'token' => 'Token penukaran tidak valid.',
            ]);
        }

        $hash = RedemptionToken::hashToken($rawToken);
        $key = $idempotencyKey ?? Str::uuid()->toString();

        return $this->idempotency->run(
            $business,
            $actor,
            'redemption.confirm',
            $key,
            ['token_hash' => $hash],
            function () use ($business, $hash, $actor): RewardRedemption {
                return DB::transaction(function () use ($business, $hash, $actor): RewardRedemption {
                    $token = RedemptionToken::query()
                        ->where('token_hash', $hash)
                        ->lockForUpdate()
                        ->first();

                    if ($token === null || (int) $token->business_id !== (int) $business->getKey()) {
                        throw ValidationException::withMessages([
                            'token' => 'Token penukaran tidak valid atau sudah kedaluwarsa.',
                        ]);
                    }

                    $redemption = RewardRedemption::query()
                        ->whereKey($token->reward_redemption_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ((int) $redemption->business_id !== (int) $business->getKey()) {
                        throw ValidationException::withMessages([
                            'token' => 'Token penukaran tidak valid atau sudah kedaluwarsa.',
                        ]);
                    }

                    if ($token->isConsumed() || ! $redemption->isPending()) {
                        throw ValidationException::withMessages([
                            'token' => 'Token penukaran sudah pernah digunakan.',
                        ]);
                    }

                    if ($token->isExpired()) {
                        throw ValidationException::withMessages([
                            'token' => 'Token penukaran sudah kedaluwarsa. Minta customer menerbitkan token baru.',
                        ]);
                    }

                    $lockedReward = LoyaltyReward::query()
                        ->whereKey($redemption->loyalty_reward_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $lockedMembership = Membership::query()
                        ->whereKey($redemption->membership_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $program = $lockedReward->program()->lockForUpdate()->firstOrFail();
                    $lockedReward->setRelation('program', $program);

                    $this->ensureEligible(
                        $business,
                        $lockedMembership,
                        $lockedReward,
                        (int) $redemption->getKey(),
                    );

                    $charged = $this->charge(
                        $business,
                        $lockedMembership,
                        $lockedReward,
                        $program,
                        $redemption,
                        $actor,
                    );

                    $mode = $lockedReward->redemption_mode ?? $program->accumulation_mode;

                    $this->consumeStock($lockedReward);

                    $redemption->forceFill([
                        'status' => RedemptionStatus::Confirmed->value,
                        'stamps_charged' => $charged,
                        'mode_applied' => $mode->value,
                        'confirmed_at' => now(),
                        'confirmed_by_user_id' => $actor->getKey(),
                    ])->save();

                    $token->forceFill(['consumed_at' => now()])->save();

                    $this->logger->log('redemption.confirmed', $actor, $business, $redemption, [
                        'redemption_id' => $redemption->getKey(),
                        'redemption_number' => $redemption->redemption_number,
                        'membership_id' => $lockedMembership->getKey(),
                        'reward_id' => $lockedReward->getKey(),
                        'stamps_charged' => $charged,
                        'mode' => $mode->value,
                        'channel' => 'qr',
                    ]);

                    $customer = $lockedMembership->customer;

                    if ($customer !== null) {
                        $this->notifyRedemption(
                            NotificationType::RedemptionConfirmed,
                            $customer,
                            $business,
                            $redemption,
                            'Penukaran "'.$lockedReward->name.'" Anda telah dikonfirmasi. '.$charged.' stamp dipotong.',
                            ['stamps_charged' => $charged],
                        );
                    }

                    return $redemption->refresh()->load(['reward', 'membership', 'wallet', 'token']);
                });
            },
        );
    }

    public function fulfill(
        Business $business,
        RewardRedemption $redemption,
        User $actor,
        ?string $idempotencyKey = null,
    ): RewardRedemption {
        $this->authorizeRedeem($business, $actor);
        $this->ensureRedemptionBelongsToBusiness($business, $redemption);

        $key = $idempotencyKey ?? Str::uuid()->toString();

        return $this->idempotency->run(
            $business,
            $actor,
            'redemption.fulfill',
            $key,
            ['redemption_id' => $redemption->getKey()],
            function () use ($business, $redemption, $actor): RewardRedemption {
                return DB::transaction(function () use ($business, $redemption, $actor): RewardRedemption {
                    $locked = RewardRedemption::query()
                        ->whereKey($redemption->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($locked->isFulfilled()) {
                        return $locked->load(['reward', 'membership', 'token']);
                    }

                    if (! $locked->canBeFulfilled()) {
                        throw ValidationException::withMessages([
                            'status' => 'Hanya penukaran terkonfirmasi yang dapat diserahkan.',
                        ]);
                    }

                    $locked->forceFill([
                        'status' => RedemptionStatus::Fulfilled->value,
                        'fulfilled_at' => now(),
                        'fulfilled_by_user_id' => $actor->getKey(),
                    ])->save();

                    $this->logger->log('redemption.fulfilled', $actor, $business, $locked, [
                        'redemption_id' => $locked->getKey(),
                        'redemption_number' => $locked->redemption_number,
                    ]);

                    $customer = $locked->membership?->customer;

                    if ($customer !== null) {
                        $this->notifyRedemption(
                            NotificationType::RedemptionFulfilled,
                            $customer,
                            $business,
                            $locked,
                            'Penukaran "'.($locked->reward?->name ?? 'reward').'" Anda telah diserahkan.',
                        );
                    }

                    return $locked->refresh()->load(['reward', 'membership', 'token']);
                });
            },
        );
    }

    public function cancel(
        Business $business,
        RewardRedemption $redemption,
        User $actor,
        string $reason,
        ?string $idempotencyKey = null,
    ): RewardRedemption {
        $this->authorizeRedeem($business, $actor);
        $this->ensureRedemptionBelongsToBusiness($business, $redemption);

        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan pembatalan wajib diisi.',
            ]);
        }

        $key = $idempotencyKey ?? Str::uuid()->toString();

        return $this->idempotency->run(
            $business,
            $actor,
            'redemption.cancel',
            $key,
            ['redemption_id' => $redemption->getKey(), 'reason' => $reason],
            function () use ($business, $redemption, $actor, $reason): RewardRedemption {
                return DB::transaction(function () use ($business, $redemption, $actor, $reason): RewardRedemption {
                    $locked = RewardRedemption::query()
                        ->whereKey($redemption->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($locked->isCancelled()) {
                        return $locked->load(['reward', 'membership', 'token']);
                    }

                    if ($locked->isFulfilled()) {
                        throw ValidationException::withMessages([
                            'status' => 'Penukaran yang sudah diserahkan tidak dapat dibatalkan.',
                        ]);
                    }

                    if ($locked->isExpired()) {
                        throw ValidationException::withMessages([
                            'status' => 'Penukaran yang sudah kedaluwarsa tidak dapat dibatalkan.',
                        ]);
                    }

                    $reward = LoyaltyReward::query()
                        ->whereKey($locked->loyalty_reward_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $stampsToRestore = 0;

                    if ($locked->isConfirmed()) {
                        $stampsToRestore = max(
                            0,
                            (int) $locked->stamps_charged - (int) $locked->stamps_restored,
                        );

                        if ($stampsToRestore > 0) {
                            $wallet = LoyaltyWallet::query()
                                ->whereKey($locked->loyalty_wallet_id)
                                ->lockForUpdate()
                                ->firstOrFail();

                            $chargeLedgerIds = StampLedger::query()
                                ->where('redemption_id', $locked->getKey())
                                ->whereIn('entry_type', [
                                    LedgerEntryType::Redeem->value,
                                    LedgerEntryType::Reset->value,
                                ])
                                ->pluck('id');

                            if ($chargeLedgerIds->isNotEmpty()) {
                                StampLotConsumption::query()
                                    ->whereIn('consumption_ledger_id', $chargeLedgerIds)
                                    ->delete();
                            }

                            $this->wallets->post(
                                $wallet,
                                LedgerEntryType::Reversal,
                                $stampsToRestore,
                                [
                                    'idempotency_key' => 'redeem-cancel:'.$locked->getKey(),
                                    'redemption_id' => $locked->getKey(),
                                    'source_type' => RewardRedemption::class,
                                    'source_id' => $locked->getKey(),
                                    'reason' => 'Pembatalan penukaran: '.$reason,
                                    'actor' => $actor,
                                ],
                            );
                        }

                        $reward->forceFill([
                            'redeemed_quantity' => max(0, (int) $reward->redeemed_quantity - 1),
                        ])->save();
                    }

                    $locked->forceFill([
                        'status' => RedemptionStatus::Cancelled->value,
                        'cancelled_at' => now(),
                        'cancel_reason' => $reason,
                        'stamps_restored' => (int) $locked->stamps_restored + $stampsToRestore,
                    ])->save();

                    $this->consumeToken((int) $locked->getKey());

                    $this->logger->log('redemption.cancelled', $actor, $business, $locked, [
                        'redemption_id' => $locked->getKey(),
                        'redemption_number' => $locked->redemption_number,
                        'stamps_restored' => $stampsToRestore,
                        'reason' => $reason,
                    ]);

                    $customer = $locked->membership?->customer;

                    if ($customer !== null) {
                        $this->notifyRedemption(
                            NotificationType::RedemptionCancelled,
                            $customer,
                            $business,
                            $locked,
                            'Penukaran "'.($locked->reward?->name ?? 'reward').'" Anda telah dibatalkan. '
                                .$stampsToRestore.' stamp dikembalikan.',
                            ['stamps_restored' => $stampsToRestore],
                        );
                    }

                    return $locked->refresh()->load(['reward', 'membership', 'token']);
                });
            },
        );
    }

    /**
     * Re-issue a token for a pending redemption. The previous token is invalidated.
     */
    public function reissueToken(Business $business, RewardRedemption $redemption, User $actor): string
    {
        $this->ensureRedemptionBelongsToBusiness($business, $redemption);

        $isOwner = (int) $redemption->membership->customer_id === (int) $actor->getKey();

        if (! $isOwner) {
            $this->authorizeRedeem($business, $actor);
        }

        return DB::transaction(function () use ($business, $redemption, $actor): string {
            $locked = RewardRedemption::query()
                ->whereKey($redemption->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $locked->business_id !== (int) $business->getKey()) {
                throw ValidationException::withMessages([
                    'redemption' => 'Penukaran bukan milik usaha ini.',
                ]);
            }

            if (! $locked->isPending()) {
                throw ValidationException::withMessages([
                    'redemption' => 'Token hanya dapat diterbitkan ulang untuk penukaran yang masih menunggu.',
                ]);
            }

            $rawToken = $this->issueToken($locked);

            $this->logger->log('redemption.token_reissued', $actor, $business, $locked, [
                'redemption_id' => $locked->getKey(),
                'redemption_number' => $locked->redemption_number,
            ]);

            return $rawToken;
        });
    }

    /**
     * Mark pending redemptions whose QR token expired. Stamps and stock were
     * never charged, so this only releases the member quota.
     */
    public function expirePending(): int
    {
        $expired = 0;

        RedemptionToken::query()
            ->whereNull('consumed_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($tokens) use (&$expired): void {
                foreach ($tokens as $token) {
                    $affected = null;

                    DB::transaction(function () use ($token, &$expired, &$affected): void {
                        $lockedToken = RedemptionToken::query()
                            ->whereKey($token->getKey())
                            ->lockForUpdate()
                            ->first();

                        if ($lockedToken === null
                            || $lockedToken->isConsumed()
                            || $lockedToken->expires_at->isFuture()) {
                            return;
                        }

                        $redemption = RewardRedemption::query()
                            ->whereKey($lockedToken->reward_redemption_id)
                            ->lockForUpdate()
                            ->first();

                        if ($redemption === null || ! $redemption->isPending()) {
                            return;
                        }

                        $redemption->forceFill([
                            'status' => RedemptionStatus::Expired->value,
                            'expired_at' => now(),
                        ])->save();

                        $this->logger->log('redemption.expired', null, $redemption->business, $redemption, [
                            'redemption_id' => $redemption->getKey(),
                            'redemption_number' => $redemption->redemption_number,
                        ]);

                        $affected = $redemption;
                        $expired++;
                    });

                    if ($affected !== null) {
                        $customer = $affected->membership?->customer;

                        if ($customer !== null) {
                            $this->notifyRedemption(
                                NotificationType::RedemptionExpired,
                                $customer,
                                $affected->business,
                                $affected,
                                'Penukaran "'.($affected->reward?->name ?? 'reward').'" Anda telah kedaluwarsa. '
                                    .'Terbitkan ulang token bila masih ingin menukar.',
                            );
                        }
                    }
                }
            });

        return $expired;
    }

    private function charge(
        Business $business,
        Membership $membership,
        LoyaltyReward $reward,
        LoyaltyProgram $program,
        RewardRedemption $redemption,
        User $actor,
    ): int {
        $wallet = $this->wallets->walletFor($business, $membership, $program);

        $this->expiry->expireDueForWallet($wallet);
        $wallet->refresh();

        $balance = (int) $wallet->balance_stamps;
        $stampCost = (int) $reward->stamp_cost;

        if ($balance < $stampCost) {
            throw ValidationException::withMessages([
                'reward' => 'Stamp tidak cukup. Butuh '.$stampCost.' stamp, saldo saat ini '.$balance.'.',
            ]);
        }

        $mode = $reward->redemption_mode ?? $program->accumulation_mode;
        $stamps = $mode === AccumulationMode::ResetOnReward ? $balance : $stampCost;

        if ($stamps <= 0) {
            throw ValidationException::withMessages([
                'reward' => 'Tidak ada stamp yang dapat ditukar.',
            ]);
        }

        $type = $mode === AccumulationMode::ResetOnReward
            ? LedgerEntryType::Reset
            : LedgerEntryType::Redeem;

        $ledger = $this->wallets->post($wallet, $type, -$stamps, [
            'idempotency_key' => ($type === LedgerEntryType::Reset ? 'reset:' : 'redeem:')
                .$redemption->getKey(),
            'redemption_id' => $redemption->getKey(),
            'source_type' => RewardRedemption::class,
            'source_id' => $redemption->getKey(),
            'reason' => 'Penukaran reward '.$reward->name,
            'actor' => $actor,
        ]);

        $this->wallets->consumeLots($wallet, $stamps, $ledger);

        return $stamps;
    }

    private function consumeStock(LoyaltyReward $reward): void
    {
        if ($reward->isSoldOut()) {
            throw ValidationException::withMessages([
                'reward' => 'Stok reward sudah habis.',
            ]);
        }

        $reward->forceFill([
            'redeemed_quantity' => (int) $reward->redeemed_quantity + 1,
        ])->save();
    }

    /**
     * Notify the customer after the transaction commits. The redemption number
     * is the only identifier exposed; raw tokens are never included.
     *
     * @param  array<string, mixed>  $data
     */
    private function notifyRedemption(
        NotificationType $type,
        User $customer,
        Business $business,
        RewardRedemption $redemption,
        string $message,
        array $data = [],
    ): void {
        $this->notifications->dispatch(
            $customer,
            $type,
            $type->label(),
            $message,
            $business,
            array_merge(['redemption_number' => $redemption->redemption_number], $data),
        );
    }

    private function ensureEligible(
        Business $business,
        Membership $membership,
        LoyaltyReward $reward,
        ?int $ignoreRedemptionId = null,
    ): void {
        $eligibility = $this->eligibility($business, $membership, $reward, $ignoreRedemptionId);

        if (! $eligibility['eligible']) {
            throw ValidationException::withMessages([
                'reward' => implode(' ', $eligibility['reasons']),
            ]);
        }
    }

    private function issueToken(RewardRedemption $redemption): string
    {
        RedemptionToken::query()
            ->where('reward_redemption_id', $redemption->getKey())
            ->delete();

        $rawToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        RedemptionToken::create([
            'business_id' => $redemption->business_id,
            'reward_redemption_id' => $redemption->getKey(),
            'token_hash' => RedemptionToken::hashToken($rawToken),
            'expires_at' => now()->addMinutes(self::TOKEN_TTL_MINUTES),
            'consumed_at' => null,
            'created_at' => now(),
        ]);

        return $rawToken;
    }

    private function consumeToken(int $redemptionId): void
    {
        RedemptionToken::query()
            ->where('reward_redemption_id', $redemptionId)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);
    }

    private function walletQuery(LoyaltyReward $reward, Membership $membership): ?LoyaltyWallet
    {
        return LoyaltyWallet::query()
            ->where('business_id', $reward->business_id)
            ->where('membership_id', $membership->getKey())
            ->where('loyalty_program_id', $reward->loyalty_program_id)
            ->where('cycle_number', 1)
            ->first();
    }

    private function nextRedemptionNumber(Business $business): string
    {
        $locked = Business::query()
            ->whereKey($business->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        do {
            $sequence = (int) $locked->redemption_number_sequence + 1;
            $locked->forceFill(['redemption_number_sequence' => $sequence])->save();

            $candidate = 'RDM-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
        } while (RewardRedemption::query()
            ->where('business_id', $locked->getKey())
            ->where('redemption_number', $candidate)
            ->exists());

        return $candidate;
    }

    private function authorizeRedeem(Business $business, User $actor): void
    {
        Gate::forUser($actor)->authorize('redeemRewards', $business);
    }

    private function ensureBusinessIsActive(Business $business): void
    {
        if (! $business->isActive()) {
            throw ValidationException::withMessages([
                'business' => 'Usaha belum aktif sehingga penukaran belum dapat diproses.',
            ]);
        }
    }

    private function ensureMembershipBelongsToBusiness(Business $business, Membership $membership): void
    {
        if ((int) $membership->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'membership' => 'Membership bukan milik usaha ini.',
            ]);
        }
    }

    private function ensureRewardBelongsToBusiness(Business $business, LoyaltyReward $reward): void
    {
        if ((int) $reward->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'reward' => 'Reward bukan milik usaha ini.',
            ]);
        }
    }

    private function ensureRedemptionBelongsToBusiness(Business $business, RewardRedemption $redemption): void
    {
        if ((int) $redemption->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'redemption' => 'Penukaran bukan milik usaha ini.',
            ]);
        }
    }
}
