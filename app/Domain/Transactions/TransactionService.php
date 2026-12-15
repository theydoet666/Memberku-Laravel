<?php

namespace App\Domain\Transactions;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Loyalty\Enums\ExpiryMode;
use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Loyalty\Enums\ProgramStatus;
use App\Domain\Loyalty\StampRuleEvaluator;
use App\Domain\Loyalty\Stamps\StampContext;
use App\Domain\Loyalty\Stamps\StampEvaluation;
use App\Domain\Loyalty\Stamps\StampItem;
use App\Domain\Loyalty\StampWalletService;
use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Notifications\NotificationService;
use App\Domain\Platform\SubscriptionUsageService;
use App\Domain\Transactions\Enums\TransactionItemType;
use App\Domain\Transactions\Enums\TransactionStatus;
use App\Domain\Transactions\Exceptions\ReversalRequiresReviewException;
use App\Models\Business;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramVersion;
use App\Models\LoyaltyWallet;
use App\Models\Membership;
use App\Models\StampLedger;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TransactionService
{
    public function __construct(
        private ActivityLogger $logger,
        private StampRuleEvaluator $evaluator,
        private StampWalletService $wallets,
        private IdempotencyService $idempotency,
        private NotificationService $notifications,
        private SubscriptionUsageService $subscriptionUsage,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDraft(
        Business $business,
        Membership $membership,
        array $data,
        User $actor,
        ?string $idempotencyKey = null,
    ): Transaction {
        $this->authorizeCreate($business, $actor);
        $this->ensureBusinessIsActive($business);
        $this->ensureMembershipBelongsToBusiness($business, $membership);

        if (! $membership->isActive()) {
            throw ValidationException::withMessages([
                'membership' => 'Transaksi hanya dapat dibuat untuk membership aktif.',
            ]);
        }

        $prepared = $this->validatedData($business, $data);
        $key = $idempotencyKey ?? Str::uuid()->toString();
        $hashPayload = [
            'membership_id' => $membership->getKey(),
            'occurred_at' => $data['occurred_at'] ?? null,
            'discount_amount' => $prepared['discount_amount'],
            'tax_amount' => $prepared['tax_amount'],
            'notes' => $prepared['notes'],
            'items' => $prepared['items'],
        ];

        return $this->idempotency->run(
            $business,
            $actor,
            'transaction.create',
            $key,
            $hashPayload,
            function () use ($business, $membership, $prepared, $actor, $key): Transaction {
                return DB::transaction(function () use ($business, $membership, $prepared, $actor, $key): Transaction {
                    $existing = Transaction::query()
                        ->where('business_id', $business->getKey())
                        ->where('idempotency_key', $key)
                        ->lockForUpdate()
                        ->first();

                    if ($existing !== null) {
                        return $existing;
                    }

                    $number = $this->nextTransactionNumber($business);

                    $transaction = Transaction::create([
                        'business_id' => $business->getKey(),
                        'membership_id' => $membership->getKey(),
                        'transaction_number' => $number,
                        'idempotency_key' => $key,
                        'subtotal' => $prepared['subtotal'],
                        'discount_amount' => $prepared['discount_amount'],
                        'tax_amount' => $prepared['tax_amount'],
                        'total_amount' => $prepared['total_amount'],
                        'refunded_amount' => '0.00',
                        'currency' => $business->currency,
                        'status' => TransactionStatus::Draft->value,
                        'occurred_at' => $prepared['occurred_at'],
                        'recorded_by' => $actor->getKey(),
                        'reversed_stamps' => 0,
                        'notes' => $prepared['notes'],
                    ]);

                    $this->replaceItems($transaction, $prepared['items']);

                    $this->logger->log('transaction.created', $actor, $business, $transaction, [
                        'membership_id' => $membership->getKey(),
                        'transaction_number' => $transaction->transaction_number,
                        'total_amount' => $transaction->total_amount,
                    ]);

                    return $transaction->refresh();
                });
            },
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(
        Business $business,
        Transaction $transaction,
        array $data,
        User $actor,
    ): Transaction {
        $this->authorizeCreate($business, $actor);
        $this->ensureBusinessIsActive($business);
        $this->ensureTransactionBelongsToBusiness($business, $transaction);

        $prepared = $this->validatedData($business, $data);

        return DB::transaction(function () use ($business, $transaction, $prepared, $actor): Transaction {
            $locked = Transaction::query()
                ->whereKey($transaction->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya transaksi draf yang dapat diubah.',
                ]);
            }

            $locked->forceFill([
                'subtotal' => $prepared['subtotal'],
                'discount_amount' => $prepared['discount_amount'],
                'tax_amount' => $prepared['tax_amount'],
                'total_amount' => $prepared['total_amount'],
                'occurred_at' => $prepared['occurred_at'],
                'notes' => $prepared['notes'],
                'currency' => $business->currency,
            ])->save();

            $locked->items()->delete();
            $this->replaceItems($locked, $prepared['items']);

            $this->logger->log('transaction.updated', $actor, $business, $locked, [
                'transaction_number' => $locked->transaction_number,
                'total_amount' => $locked->total_amount,
            ]);

            return $locked->refresh();
        });
    }

    public function complete(
        Business $business,
        Transaction $transaction,
        User $actor,
        ?string $idempotencyKey = null,
    ): Transaction {
        $this->authorizeCreate($business, $actor);
        $this->ensureBusinessIsActive($business);
        $this->ensureTransactionBelongsToBusiness($business, $transaction);

        $key = $idempotencyKey ?? Str::uuid()->toString();

        return $this->idempotency->run(
            $business,
            $actor,
            'transaction.complete',
            $key,
            ['transaction_id' => $transaction->getKey()],
            fn (): Transaction => $this->performCompletion($business, $transaction, $actor),
        );
    }

    public function void(
        Business $business,
        Transaction $transaction,
        User $actor,
        string $reason,
        ?string $idempotencyKey = null,
    ): Transaction {
        $this->authorizeVoid($business, $actor);
        $this->ensureBusinessIsActive($business);
        $this->ensureTransactionBelongsToBusiness($business, $transaction);

        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan void wajib diisi.',
            ]);
        }

        $key = $idempotencyKey ?? Str::uuid()->toString();

        return $this->idempotency->run(
            $business,
            $actor,
            'transaction.void',
            $key,
            ['transaction_id' => $transaction->getKey(), 'reason' => $reason],
            function () use ($business, $transaction, $actor, $reason, $key): Transaction {
                return DB::transaction(function () use ($business, $transaction, $actor, $reason, $key): Transaction {
                    $locked = Transaction::query()
                        ->whereKey($transaction->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($locked->status === TransactionStatus::Voided) {
                        return $locked;
                    }

                    if (! $locked->canBeReversed()) {
                        throw ValidationException::withMessages([
                            'status' => 'Hanya transaksi selesai yang dapat di-void.',
                        ]);
                    }

                    $earned = $this->earnedStamps($locked);
                    $actual = $this->reverseStamps($locked, $earned, $reason, $actor, $key, LedgerEntryType::Reversal);

                    $locked->forceFill([
                        'status' => TransactionStatus::Voided->value,
                        'reversed_stamps' => (int) $locked->reversed_stamps + $actual,
                    ])->save();

                    $this->logger->log('transaction.voided', $actor, $business, $locked, [
                        'transaction_number' => $locked->transaction_number,
                        'reversed_stamps' => $actual,
                        'reason' => $reason,
                    ]);

                    return $locked->refresh();
                });
            },
        );
    }

    public function refund(
        Business $business,
        Transaction $transaction,
        User $actor,
        string $amount,
        string $reason,
        ?string $idempotencyKey = null,
    ): Transaction {
        $this->authorizeVoid($business, $actor);
        $this->ensureBusinessIsActive($business);
        $this->ensureTransactionBelongsToBusiness($business, $transaction);

        $amount = bcadd($amount === '' ? '0' : $amount, '0', 2);
        $reason = trim($reason);

        if (bccomp($amount, '0', 2) <= 0) {
            throw ValidationException::withMessages([
                'refund_amount' => 'Nominal refund harus lebih dari nol.',
            ]);
        }

        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan refund wajib diisi.',
            ]);
        }

        $key = $idempotencyKey ?? Str::uuid()->toString();

        return $this->idempotency->run(
            $business,
            $actor,
            'transaction.refund',
            $key,
            [
                'transaction_id' => $transaction->getKey(),
                'amount' => $amount,
                'reason' => $reason,
            ],
            function () use ($business, $transaction, $actor, $amount, $reason, $key): Transaction {
                return DB::transaction(function () use ($business, $transaction, $actor, $amount, $reason, $key): Transaction {
                    $locked = Transaction::query()
                        ->whereKey($transaction->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($locked->status === TransactionStatus::Refunded) {
                        return $locked;
                    }

                    if (! $locked->canBeReversed()) {
                        throw ValidationException::withMessages([
                            'status' => 'Hanya transaksi selesai yang dapat direfund.',
                        ]);
                    }

                    $total = bcadd((string) $locked->total_amount, '0', 2);
                    $refunded = bcadd((string) $locked->refunded_amount, '0', 2);
                    $newRefunded = bcadd($refunded, $amount, 2);

                    if (bccomp($newRefunded, $total, 2) > 0) {
                        throw ValidationException::withMessages([
                            'refund_amount' => 'Total refund melebihi nilai transaksi.',
                        ]);
                    }

                    $earned = $this->earnedStamps($locked);
                    $target = $this->refundStampTarget($earned, $newRefunded, $total);
                    $delta = max(0, $target - (int) $locked->reversed_stamps);

                    $actual = $delta > 0
                        ? $this->reverseStamps($locked, $delta, $reason, $actor, $key, LedgerEntryType::Reversal)
                        : 0;

                    $status = bccomp($newRefunded, $total, 2) >= 0
                        ? TransactionStatus::Refunded
                        : TransactionStatus::PartiallyRefunded;

                    $locked->forceFill([
                        'refunded_amount' => $newRefunded,
                        'status' => $status->value,
                        'reversed_stamps' => (int) $locked->reversed_stamps + $actual,
                    ])->save();

                    $this->logger->log('transaction.refunded', $actor, $business, $locked, [
                        'transaction_number' => $locked->transaction_number,
                        'refund_amount' => $amount,
                        'refunded_total' => $newRefunded,
                        'reversed_stamps' => $actual,
                        'reason' => $reason,
                    ]);

                    return $locked->refresh();
                });
            },
        );
    }

    public function adjustStamps(
        Business $business,
        Membership $membership,
        LoyaltyProgram $program,
        int $delta,
        string $reason,
        User $actor,
        ?string $idempotencyKey = null,
    ): StampLedger {
        Gate::forUser($actor)->authorize('manageLoyalty', $business);

        $this->ensureBusinessIsActive($business);
        $this->ensureMembershipBelongsToBusiness($business, $membership);

        if ((int) $program->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'program' => 'Program bukan milik usaha ini.',
            ]);
        }

        if ($program->isEnded()) {
            throw ValidationException::withMessages([
                'program' => 'Program yang sudah berakhir tidak dapat disesuaikan.',
            ]);
        }

        if ($delta === 0) {
            throw ValidationException::withMessages([
                'stamps' => 'Jumlah penyesuaian tidak boleh nol.',
            ]);
        }

        if (abs($delta) > 1_000_000) {
            throw ValidationException::withMessages([
                'stamps' => 'Jumlah penyesuaian terlalu besar.',
            ]);
        }

        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan penyesuaian wajib diisi.',
            ]);
        }

        $key = $idempotencyKey ?? Str::uuid()->toString();

        return $this->idempotency->run(
            $business,
            $actor,
            'stamp.adjust',
            $key,
            [
                'membership_id' => $membership->getKey(),
                'program_id' => $program->getKey(),
                'delta' => $delta,
                'reason' => $reason,
            ],
            function () use ($business, $membership, $program, $delta, $reason, $actor, $key): StampLedger {
                return DB::transaction(function () use ($business, $membership, $program, $delta, $reason, $actor, $key): StampLedger {
                    $wallet = $this->wallets->walletFor($business, $membership, $program);

                    $ledger = $this->wallets->post(
                        $wallet,
                        LedgerEntryType::Adjustment,
                        $delta,
                        [
                            'idempotency_key' => 'adjust:'.$key,
                            'source_type' => 'manual_adjustment',
                            'source_id' => $actor->getKey(),
                            'reason' => $reason,
                            'actor' => $actor,
                        ],
                    );

                    if ($delta < 0) {
                        $this->wallets->consumeLots($wallet, abs($delta), $ledger);
                    }

                    $this->logger->log('loyalty.stamps_adjusted', $actor, $business, $ledger, [
                        'wallet_id' => $wallet->getKey(),
                        'membership_id' => $membership->getKey(),
                        'program_id' => $program->getKey(),
                        'delta' => $delta,
                        'reason' => $reason,
                    ]);

                    return $ledger;
                });
            },
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validatedData(Business $business, array $data): array
    {
        $validated = Validator::make($data, [
            'occurred_at' => ['nullable', 'date'],
            'discount_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'tax_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_code' => ['nullable', 'string', 'max:80'],
            'items.*.item_name' => ['required', 'string', 'max:180'],
            'items.*.item_type' => ['nullable', Rule::enum(TransactionItemType::class)],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:999999'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'items.*.metadata' => ['nullable', 'array'],
        ])->validate();

        $items = [];
        $subtotal = '0.00';

        foreach ($validated['items'] as $item) {
            $quantity = bcadd((string) $item['quantity'], '0', 3);
            $unitPrice = bcadd((string) $item['unit_price'], '0', 2);
            $lineTotal = bcmul($quantity, $unitPrice, 2);

            $items[] = [
                'item_code' => isset($item['item_code']) ? trim((string) $item['item_code']) : null,
                'item_name' => trim((string) $item['item_name']),
                'item_type' => $item['item_type'] ?? TransactionItemType::Other->value,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
                'metadata' => $item['metadata'] ?? null,
            ];

            $subtotal = bcadd($subtotal, $lineTotal, 2);
        }

        $discount = bcadd((string) ($validated['discount_amount'] ?? '0'), '0', 2);
        $tax = bcadd((string) ($validated['tax_amount'] ?? '0'), '0', 2);
        $total = bcsub(bcadd($subtotal, $tax, 2), $discount, 2);

        if (bccomp($total, '0', 2) < 0) {
            throw ValidationException::withMessages([
                'discount_amount' => 'Diskon tidak boleh melebihi subtotal dan pajak.',
            ]);
        }

        return [
            'occurred_at' => $this->toUtc($validated['occurred_at'] ?? null, $business->timezone),
            'discount_amount' => $discount,
            'tax_amount' => $tax,
            'subtotal' => $subtotal,
            'total_amount' => $total,
            'notes' => isset($validated['notes']) ? trim((string) $validated['notes']) : null,
            'items' => $items,
        ];
    }

    private function performCompletion(
        Business $business,
        Transaction $transaction,
        User $actor,
    ): Transaction {
        $totalStamps = 0;

        $completed = DB::transaction(function () use ($business, $transaction, $actor, &$totalStamps): Transaction {
            $locked = Transaction::query()
                ->whereKey($transaction->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === TransactionStatus::Completed) {
                return $locked;
            }

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya transaksi draf yang dapat diselesaikan.',
                ]);
            }

            $this->subscriptionUsage->consumeTransaction($business);

            $programs = LoyaltyProgram::query()
                ->where('business_id', $business->getKey())
                ->where('status', ProgramStatus::Active->value)
                ->orderBy('priority')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $context = $this->stampContext($locked);
            $snapshots = [];

            foreach ($programs as $program) {
                $rules = $program->rulesInEvaluationOrder();
                $evaluation = $this->evaluator->evaluate($program, $rules, $context);

                if (! $evaluation->isApplicable()) {
                    continue;
                }

                $programSnapshot = $this->programSnapshot($program, $evaluation);

                if ($evaluation->stamps > 0) {
                    $wallet = $this->wallets->walletFor($business, $locked->membership, $program);

                    $this->wallets->post(
                        $wallet,
                        LedgerEntryType::Earn,
                        $evaluation->stamps,
                        [
                            'idempotency_key' => 'earn:'.$locked->getKey().':'.$program->getKey(),
                            'transaction_id' => $locked->getKey(),
                            'source_type' => Transaction::class,
                            'source_id' => $locked->getKey(),
                            'rule_snapshot' => $programSnapshot,
                            'expires_at' => $this->expiresAt($program, $locked->occurred_at),
                            'actor' => $actor,
                        ],
                    );
                }

                $snapshots[] = $programSnapshot;
            }

            $totalStamps = array_sum(array_map(
                static fn (array $snapshot): int => (int) $snapshot['evaluation']['stamps'],
                $snapshots,
            ));

            $locked->forceFill([
                'status' => TransactionStatus::Completed->value,
                'completed_at' => now(),
                'rule_snapshot' => ['programs' => $snapshots],
            ])->save();

            $this->logger->log('transaction.completed', $actor, $business, $locked, [
                'transaction_number' => $locked->transaction_number,
                'programs' => count($snapshots),
                'stamps' => $totalStamps,
            ]);

            return $locked->refresh();
        });

        if ($totalStamps > 0) {
            $this->notifyTransactionCompleted($completed, $totalStamps);
        }

        return $completed;
    }

    private function notifyTransactionCompleted(Transaction $transaction, int $stamps): void
    {
        $customer = $transaction->membership?->customer;

        if ($customer === null) {
            return;
        }

        $business = $transaction->business;

        $this->notifications->dispatch(
            $customer,
            NotificationType::TransactionCompleted,
            'Stamp baru diterima',
            'Anda menerima '.$stamps.' stamp dari '.($business->name ?? 'usaha').'.',
            $business,
            [
                'transaction_number' => $transaction->transaction_number,
                'stamps' => $stamps,
            ],
        );
    }

    private function reverseStamps(
        Transaction $transaction,
        int $requested,
        string $reason,
        User $actor,
        string $idempotencyKey,
        LedgerEntryType $type,
    ): int {
        if ($requested <= 0) {
            return 0;
        }

        $lots = StampLedger::query()
            ->where('transaction_id', $transaction->getKey())
            ->where('entry_type', LedgerEntryType::Earn->value)
            ->withSum('consumptions', 'consumed_stamps')
            ->orderBy('posted_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $totalRemaining = 0;
        $blocked = 0;

        foreach ($lots as $lot) {
            $totalRemaining += $lot->remainingStamps();

            $blocked += (int) $lot->consumptions()
                ->whereHas('consumptionLedger', function ($query): void {
                    $query->whereIn('entry_type', [
                        LedgerEntryType::Redeem->value,
                        LedgerEntryType::Adjustment->value,
                        LedgerEntryType::Reset->value,
                    ]);
                })
                ->sum('consumed_stamps');
        }

        if ($requested > $totalRemaining && $blocked > 0) {
            $this->logger->log('transaction.reversal_blocked', $actor, $transaction->business, $transaction, [
                'transaction_number' => $transaction->transaction_number,
                'requested_stamps' => $requested,
                'available_stamps' => $totalRemaining,
                'blocked_stamps' => $blocked,
                'reason' => $reason,
            ]);

            throw new ReversalRequiresReviewException(
                $requested - $totalRemaining,
                'Reversal ditolak: '.($requested - $totalRemaining).' stamp sudah dipakai. '
                    .'Sesuaikan saldo secara manual lalu coba lagi.',
            );
        }

        $target = min($requested, $totalRemaining);

        if ($target <= 0) {
            return 0;
        }

        $allocations = [];
        $remainingRequest = $target;

        foreach ($lots as $lot) {
            if ($remainingRequest <= 0) {
                break;
            }

            $take = min($lot->remainingStamps(), $remainingRequest);

            if ($take <= 0) {
                continue;
            }

            $allocations[$lot->loyalty_wallet_id][] = ['lot' => $lot, 'stamps' => $take];
            $remainingRequest -= $take;
        }

        $actual = 0;

        foreach ($allocations as $walletId => $walletAllocations) {
            $wallet = LoyaltyWallet::query()
                ->whereKey($walletId)
                ->lockForUpdate()
                ->firstOrFail();

            $total = array_sum(array_column($walletAllocations, 'stamps'));

            $ledger = $this->wallets->post(
                $wallet,
                $type,
                -$total,
                [
                    'idempotency_key' => $idempotencyKey.':wallet:'.$wallet->getKey(),
                    'transaction_id' => $transaction->getKey(),
                    'source_type' => Transaction::class,
                    'source_id' => $transaction->getKey(),
                    'reason' => $reason,
                    'actor' => $actor,
                ],
            );

            foreach ($walletAllocations as $allocation) {
                $this->wallets->consumeLot(
                    $wallet,
                    $allocation['lot'],
                    $allocation['stamps'],
                    $ledger,
                );
            }

            $actual += $total;
        }

        return $actual;
    }

    private function stampContext(Transaction $transaction): StampContext
    {
        $items = $transaction->items
            ->map(fn (TransactionItem $item): StampItem => new StampItem(
                $item->item_code,
                $item->item_name,
                (string) $item->quantity,
                (string) $item->line_total,
            ))
            ->all();

        return new StampContext(
            (string) $transaction->total_amount,
            $items,
            CarbonImmutable::instance($transaction->occurred_at),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function programSnapshot(LoyaltyProgram $program, StampEvaluation $evaluation): array
    {
        $version = LoyaltyProgramVersion::query()
            ->where('loyalty_program_id', $program->getKey())
            ->where('version_number', $program->current_version)
            ->first();

        $snapshot = $version?->snapshot ?? $evaluation->snapshot;

        return [
            'program_id' => $program->getKey(),
            'version' => (int) $program->current_version,
            'program' => $snapshot['program'] ?? [],
            'rules' => $snapshot['rules'] ?? [],
            'evaluation' => [
                'stamps' => $evaluation->stamps,
                'cap_applied' => $evaluation->capApplied,
                'breakdown' => array_map(
                    static fn ($result): array => [
                        'rule_id' => $result->ruleId,
                        'rule_name' => $result->ruleName,
                        'rule_type' => $result->ruleType,
                        'priority' => $result->priority,
                        'stamps' => $result->stamps,
                        'awarded' => $result->awarded,
                        'capped_at' => $result->cappedAt,
                    ],
                    $evaluation->breakdown,
                ),
            ],
        ];
    }

    private function expiresAt(LoyaltyProgram $program, CarbonInterface $occurredAt): ?Carbon
    {
        return match ($program->expiry_mode) {
            ExpiryMode::Never => null,
            ExpiryMode::DaysAfterEarned => Carbon::instance($occurredAt)
                ->addDays((int) $program->expiry_days),
            ExpiryMode::FixedDate => $program->expiry_at
                ? Carbon::instance($program->expiry_at)
                : null,
        };
    }

    private function refundStampTarget(int $earned, string $refunded, string $total): int
    {
        if ($earned <= 0) {
            return 0;
        }

        if (bccomp($total, '0', 2) <= 0) {
            return $earned;
        }

        return (int) bcdiv(bcmul((string) $earned, $refunded, 6), $total, 0);
    }

    private function earnedStamps(Transaction $transaction): int
    {
        return (int) StampLedger::query()
            ->where('transaction_id', $transaction->getKey())
            ->where('entry_type', LedgerEntryType::Earn->value)
            ->sum('stamps_delta');
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function replaceItems(Transaction $transaction, array $items): void
    {
        foreach ($items as $item) {
            TransactionItem::create([
                'business_id' => $transaction->business_id,
                'transaction_id' => $transaction->getKey(),
                'item_code' => $item['item_code'],
                'item_name' => $item['item_name'],
                'item_type' => $item['item_type'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'line_total' => $item['line_total'],
                'metadata' => $item['metadata'],
            ]);
        }
    }

    private function nextTransactionNumber(Business $business): string
    {
        $locked = Business::query()
            ->whereKey($business->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        do {
            $sequence = (int) $locked->transaction_number_sequence + 1;
            $locked->forceFill(['transaction_number_sequence' => $sequence])->save();

            $candidate = 'TRX-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
        } while (Transaction::query()
            ->where('business_id', $locked->getKey())
            ->where('transaction_number', $candidate)
            ->exists());

        return $candidate;
    }

    private function toUtc(?string $value, string $timezone): Carbon
    {
        if ($value === null || $value === '') {
            return now();
        }

        return Carbon::parse($value, $timezone)->utc();
    }

    private function authorizeCreate(Business $business, User $actor): void
    {
        Gate::forUser($actor)->authorize('createTransaction', $business);
    }

    private function authorizeVoid(Business $business, User $actor): void
    {
        Gate::forUser($actor)->authorize('voidTransaction', $business);
    }

    private function ensureBusinessIsActive(Business $business): void
    {
        if (! $business->isActive()) {
            throw ValidationException::withMessages([
                'business' => 'Usaha belum aktif sehingga transaksi belum dapat diproses.',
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

    private function ensureTransactionBelongsToBusiness(Business $business, Transaction $transaction): void
    {
        if ((int) $transaction->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'transaction' => 'Transaksi bukan milik usaha ini.',
            ]);
        }
    }
}
