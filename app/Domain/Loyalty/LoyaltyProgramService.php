<?php

namespace App\Domain\Loyalty;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Loyalty\Enums\AccumulationMode;
use App\Domain\Loyalty\Enums\ExpiryMode;
use App\Domain\Loyalty\Enums\ProgramStatus;
use App\Domain\Loyalty\Enums\RoundingMode;
use App\Domain\Loyalty\Enums\RuleType;
use App\Domain\Loyalty\Enums\StackingMode;
use App\Domain\Loyalty\Stamps\StampContext;
use App\Domain\Loyalty\Stamps\StampEvaluation;
use App\Domain\Platform\SubscriptionUsageService;
use App\Models\Business;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramVersion;
use App\Models\LoyaltyStampRule;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LoyaltyProgramService
{
    public function __construct(
        private ActivityLogger $logger,
        private LoyaltyProgramSnapshot $snapshot,
        private StampRuleEvaluator $evaluator,
        private SubscriptionUsageService $subscriptionUsage,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Business $business, array $data, User $actor): LoyaltyProgram
    {
        $this->authorizeManage($business, $actor);
        $this->ensureBusinessIsActive($business);

        $attributes = $this->validatedProgramAttributes($business, $data);

        return DB::transaction(function () use ($business, $attributes, $actor): LoyaltyProgram {
            $this->subscriptionUsage->assertCanAddProgram($business);

            $program = LoyaltyProgram::create([
                ...$attributes,
                'business_id' => $business->getKey(),
                'status' => ProgramStatus::Draft->value,
                'current_version' => 1,
                'created_by' => $actor->getKey(),
            ]);

            $this->writeVersion($program, $actor, increment: false);

            $this->logger->log('loyalty.program_created', $actor, $business, $program, [
                'name' => $program->name,
                'version' => $program->current_version,
            ]);

            return $program->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Business $business, LoyaltyProgram $program, array $data, User $actor): LoyaltyProgram
    {
        $this->authorizeManage($business, $actor);
        $this->ensureProgramBelongsToBusiness($business, $program);
        $this->ensureProgramIsMutable($program);

        $attributes = $this->validatedProgramAttributes($business, $data, $program);

        return DB::transaction(function () use ($business, $program, $attributes, $actor): LoyaltyProgram {
            $locked = $this->lockProgram($program);
            $this->ensureProgramIsMutable($locked);

            $locked->forceFill($attributes)->save();

            if (! $locked->isDraft()) {
                $this->writeVersion($locked, $actor, increment: true);
            }

            $this->logger->log('loyalty.program_updated', $actor, $business, $locked, [
                'name' => $locked->name,
                'version' => $locked->current_version,
            ]);

            return $locked->refresh();
        });
    }

    public function changeStatus(
        Business $business,
        LoyaltyProgram $program,
        ProgramStatus $target,
        User $actor,
    ): LoyaltyProgram {
        $this->authorizeManage($business, $actor);
        $this->ensureProgramBelongsToBusiness($business, $program);
        $this->ensureBusinessIsActive($business);

        if ($program->status === $target) {
            return $program;
        }

        if (! $program->status->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => 'Status program tidak dapat diubah dari '
                    .$program->status->label().' ke '.$target->label().'.',
            ]);
        }

        if ($target === ProgramStatus::Active) {
            $this->ensureProgramCanActivate($program);
        }

        return DB::transaction(function () use ($business, $program, $target, $actor): LoyaltyProgram {
            $locked = $this->lockProgram($program);

            if (! $locked->status->canTransitionTo($target) || $locked->status === $target) {
                throw ValidationException::withMessages([
                    'status' => 'Status program sudah berubah. Muat ulang halaman dan coba lagi.',
                ]);
            }

            if ($target === ProgramStatus::Active) {
                $this->ensureProgramCanActivate($locked);
            }

            $previous = $locked->status;

            $locked->forceFill(['status' => $target->value])->save();

            if ($target === ProgramStatus::Active) {
                $this->writeVersion($locked, $actor, increment: true);
            }

            $this->logger->log('loyalty.program_status_changed', $actor, $business, $locked, [
                'from' => $previous->value,
                'to' => $target->value,
            ]);

            return $locked->refresh();
        });
    }

    public function delete(Business $business, LoyaltyProgram $program, User $actor): void
    {
        $this->authorizeManage($business, $actor);
        $this->ensureProgramBelongsToBusiness($business, $program);

        DB::transaction(function () use ($business, $program, $actor): void {
            $locked = $this->lockProgram($program);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'program' => 'Hanya program berstatus draf yang dapat dihapus. Akhiri program untuk menyimpan histori.',
                ]);
            }

            LoyaltyProgramVersion::query()
                ->where('loyalty_program_id', $locked->getKey())
                ->delete();

            LoyaltyStampRule::query()
                ->where('loyalty_program_id', $locked->getKey())
                ->delete();

            $locked->delete();

            $this->logger->log('loyalty.program_deleted', $actor, $business, null, [
                'program_id' => $locked->getKey(),
                'name' => $locked->name,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addRule(Business $business, LoyaltyProgram $program, array $data, User $actor): LoyaltyStampRule
    {
        $this->authorizeManage($business, $actor);
        $this->ensureProgramBelongsToBusiness($business, $program);
        $this->ensureProgramIsMutable($program);

        $attributes = $this->validatedRuleAttributes($program, $data);

        return DB::transaction(function () use ($business, $program, $attributes, $actor): LoyaltyStampRule {
            $locked = $this->lockProgram($program);
            $this->ensureProgramIsMutable($locked);

            $rule = LoyaltyStampRule::create([
                ...$attributes,
                'business_id' => $locked->business_id,
                'loyalty_program_id' => $locked->getKey(),
                'version' => 1,
            ]);

            if (! $locked->isDraft()) {
                $this->writeVersion($locked, $actor, increment: true);
            }

            $this->logger->log('loyalty.rule_created', $actor, $business, $rule, [
                'program_id' => $locked->getKey(),
                'rule_type' => $rule->rule_type->value,
            ]);

            return $rule->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateRule(
        Business $business,
        LoyaltyProgram $program,
        LoyaltyStampRule $rule,
        array $data,
        User $actor,
    ): LoyaltyStampRule {
        $this->authorizeManage($business, $actor);
        $this->ensureProgramBelongsToBusiness($business, $program);
        $this->ensureRuleBelongsToProgram($program, $rule);
        $this->ensureProgramIsMutable($program);

        $attributes = $this->validatedRuleAttributes($program, $data, $rule);

        return DB::transaction(function () use ($business, $program, $rule, $attributes, $actor): LoyaltyStampRule {
            $locked = $this->lockProgram($program);
            $this->ensureProgramIsMutable($locked);

            $rule = LoyaltyStampRule::query()
                ->whereKey($rule->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureRuleBelongsToProgram($locked, $rule);

            $rule->forceFill([
                ...$attributes,
                'version' => (int) $rule->version + 1,
            ])->save();

            if (! $locked->isDraft()) {
                $this->writeVersion($locked, $actor, increment: true);
            }

            $this->logger->log('loyalty.rule_updated', $actor, $business, $rule, [
                'program_id' => $locked->getKey(),
                'rule_type' => $rule->rule_type->value,
                'version' => $rule->version,
            ]);

            return $rule->refresh();
        });
    }

    public function deleteRule(
        Business $business,
        LoyaltyProgram $program,
        LoyaltyStampRule $rule,
        User $actor,
    ): void {
        $this->authorizeManage($business, $actor);
        $this->ensureProgramBelongsToBusiness($business, $program);
        $this->ensureRuleBelongsToProgram($program, $rule);
        $this->ensureProgramIsMutable($program);

        DB::transaction(function () use ($business, $program, $rule, $actor): void {
            $locked = $this->lockProgram($program);
            $this->ensureProgramIsMutable($locked);

            $rule->delete();

            if (! $locked->isDraft()) {
                $this->writeVersion($locked, $actor, increment: true);
            }

            $this->logger->log('loyalty.rule_deleted', $actor, $business, null, [
                'program_id' => $locked->getKey(),
                'rule_id' => $rule->getKey(),
                'rule_name' => $rule->name,
            ]);
        });
    }

    /**
     * Preview stamps for a hypothetical transaction. Never persists anything.
     */
    public function preview(LoyaltyProgram $program, StampContext $context): StampEvaluation
    {
        return $this->evaluator->evaluate(
            $program,
            $program->rulesInEvaluationOrder(),
            $context,
        );
    }

    /**
     * @throws ValidationException
     */
    private function ensureProgramCanActivate(LoyaltyProgram $program): void
    {
        if ($program->ends_at !== null && $program->ends_at->isPast()) {
            throw ValidationException::withMessages([
                'status' => 'Periode program sudah berakhir dan tidak dapat diaktifkan.',
            ]);
        }

        $rules = $program->rules()->where('is_active', true)->get();

        if ($rules->isEmpty()) {
            throw ValidationException::withMessages([
                'status' => 'Program harus memiliki minimal satu aturan stamp yang aktif.',
            ]);
        }

        if ($program->stacking_mode === StackingMode::Priority) {
            $duplicatePriorities = $rules->groupBy('priority')->filter(
                static fn ($group): bool => $group->count() > 1,
            );

            if ($duplicatePriorities->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'status' => 'Mode prioritas membutuhkan angka prioritas unik untuk setiap aturan aktif.',
                ]);
            }
        }

        $this->ensureNoConflictingProgram($program);
    }

    /**
     * Overlapping active programs must share a stacking mode and have unique
     * priorities. Anything else would silently award stamps twice.
     *
     * @throws ValidationException
     */
    private function ensureNoConflictingProgram(LoyaltyProgram $program): void
    {
        $query = LoyaltyProgram::query()
            ->where('business_id', $program->business_id)
            ->where('status', ProgramStatus::Active->value)
            ->whereKeyNot($program->getKey());

        if ($program->ends_at !== null) {
            $query->where(function (Builder $query) use ($program): void {
                $query->whereNull('starts_at')
                    ->orWhere('starts_at', '<=', $program->ends_at);
            });
        }

        if ($program->starts_at !== null) {
            $query->where(function (Builder $query) use ($program): void {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>=', $program->starts_at);
            });
        }

        foreach ($query->get() as $other) {
            if ($other->stacking_mode !== $program->stacking_mode) {
                throw ValidationException::withMessages([
                    'status' => 'Program '.$other->name.' aktif pada periode yang sama dengan mode akumulasi berbeda. Samakan mode atau atur periodenya.',
                ]);
            }

            if ((int) $other->priority === (int) $program->priority) {
                throw ValidationException::withMessages([
                    'status' => 'Program '.$other->name.' aktif pada periode yang sama dengan prioritas yang sama. Gunakan prioritas berbeda.',
                ]);
            }
        }
    }

    private function writeVersion(LoyaltyProgram $program, User $actor, bool $increment): LoyaltyProgramVersion
    {
        if ($increment) {
            $program->forceFill(['current_version' => (int) $program->current_version + 1])->save();
        }

        $program->refresh()->load('rules');

        return LoyaltyProgramVersion::create([
            'business_id' => $program->business_id,
            'loyalty_program_id' => $program->getKey(),
            'version_number' => $program->current_version,
            'snapshot' => $this->snapshot->make($program, $program->rules),
            'created_by' => $actor->getKey(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validatedProgramAttributes(
        Business $business,
        array $data,
        ?LoyaltyProgram $existing = null,
    ): array {
        $timezone = (string) ($data['timezone'] ?? $existing?->timezone ?? $business->timezone);

        if (! in_array($timezone, timezone_identifiers_list(), true)) {
            throw ValidationException::withMessages([
                'timezone' => 'Zona waktu tidak valid.',
            ]);
        }

        $input = [
            'name' => $data['name'] ?? $existing?->name,
            'description' => array_key_exists('description', $data)
                ? $data['description']
                : $existing?->description,
            'starts_at' => array_key_exists('starts_at', $data)
                ? $data['starts_at']
                : $existing?->starts_at?->toIso8601String(),
            'ends_at' => array_key_exists('ends_at', $data)
                ? $data['ends_at']
                : $existing?->ends_at?->toIso8601String(),
            'accumulation_mode' => $data['accumulation_mode']
                ?? $existing?->accumulation_mode?->value
                ?? AccumulationMode::DeductCost->value,
            'expiry_mode' => $data['expiry_mode']
                ?? $existing?->expiry_mode?->value
                ?? ExpiryMode::Never->value,
            'expiry_days' => array_key_exists('expiry_days', $data)
                ? $data['expiry_days']
                : $existing?->expiry_days,
            'expiry_at' => array_key_exists('expiry_at', $data)
                ? $data['expiry_at']
                : $existing?->expiry_at?->toIso8601String(),
            'stacking_mode' => $data['stacking_mode']
                ?? $existing?->stacking_mode?->value
                ?? StackingMode::HighestOnly->value,
            'priority' => $data['priority'] ?? $existing?->priority ?? 100,
            'minimum_transaction_amount' => array_key_exists('minimum_transaction_amount', $data)
                ? $data['minimum_transaction_amount']
                : $existing?->minimum_transaction_amount,
            'max_stamps_per_transaction' => array_key_exists('max_stamps_per_transaction', $data)
                ? $data['max_stamps_per_transaction']
                : $existing?->max_stamps_per_transaction,
        ];

        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'accumulation_mode' => ['required', Rule::enum(AccumulationMode::class)],
            'expiry_mode' => ['required', Rule::enum(ExpiryMode::class)],
            'expiry_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'expiry_at' => ['nullable', 'date'],
            'stacking_mode' => ['required', Rule::enum(StackingMode::class)],
            'priority' => ['required', 'integer', 'min:1', 'max:9999'],
            'minimum_transaction_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'max_stamps_per_transaction' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ])->validate();

        $expiryMode = ExpiryMode::from($validated['expiry_mode']);

        if ($expiryMode->requiresDays() && empty($validated['expiry_days'])) {
            throw ValidationException::withMessages([
                'expiry_days' => 'Jumlah hari kedaluwarsa wajib diisi.',
            ]);
        }

        if ($expiryMode->requiresDate() && empty($validated['expiry_at'])) {
            throw ValidationException::withMessages([
                'expiry_at' => 'Tanggal kedaluwarsa wajib diisi.',
            ]);
        }

        $startsAt = $this->toUtc($validated['starts_at'] ?? null, $timezone);
        $endsAt = $this->toUtc($validated['ends_at'] ?? null, $timezone);

        if ($startsAt !== null && $endsAt !== null && $endsAt->lte($startsAt)) {
            throw ValidationException::withMessages([
                'ends_at' => 'Tanggal selesai harus setelah tanggal mulai.',
            ]);
        }

        return [
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'timezone' => $timezone,
            'accumulation_mode' => $validated['accumulation_mode'],
            'expiry_mode' => $validated['expiry_mode'],
            'expiry_days' => $expiryMode->requiresDays() ? (int) $validated['expiry_days'] : null,
            'expiry_at' => $expiryMode->requiresDate()
                ? $this->toUtc($validated['expiry_at'], $timezone)
                : null,
            'stacking_mode' => $validated['stacking_mode'],
            'priority' => (int) $validated['priority'],
            'minimum_transaction_amount' => $validated['minimum_transaction_amount'] ?? null,
            'max_stamps_per_transaction' => isset($validated['max_stamps_per_transaction'])
                ? (int) $validated['max_stamps_per_transaction']
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validatedRuleAttributes(
        LoyaltyProgram $program,
        array $data,
        ?LoyaltyStampRule $existing = null,
    ): array {
        $input = [
            'name' => $data['name'] ?? $existing?->name,
            'rule_type' => $data['rule_type'] ?? $existing?->rule_type?->value,
            'priority' => $data['priority'] ?? $existing?->priority ?? 100,
            'is_active' => array_key_exists('is_active', $data)
                ? (bool) $data['is_active']
                : ($existing?->is_active ?? true),
            'minimum_amount' => array_key_exists('minimum_amount', $data)
                ? $data['minimum_amount']
                : $existing?->minimum_amount,
            'amount_step' => array_key_exists('amount_step', $data)
                ? $data['amount_step']
                : $existing?->amount_step,
            'stamps_per_step' => array_key_exists('stamps_per_step', $data)
                ? $data['stamps_per_step']
                : $existing?->stamps_per_step,
            'stamps_per_transaction' => array_key_exists('stamps_per_transaction', $data)
                ? $data['stamps_per_transaction']
                : $existing?->stamps_per_transaction,
            'max_stamps_per_transaction' => array_key_exists('max_stamps_per_transaction', $data)
                ? $data['max_stamps_per_transaction']
                : $existing?->max_stamps_per_transaction,
            'rounding' => $data['rounding']
                ?? $existing?->rounding?->value
                ?? RoundingMode::Floor->value,
            'valid_from' => array_key_exists('valid_from', $data)
                ? $data['valid_from']
                : $existing?->valid_from?->toIso8601String(),
            'valid_until' => array_key_exists('valid_until', $data)
                ? $data['valid_until']
                : $existing?->valid_until?->toIso8601String(),
            'items' => $data['items'] ?? ($existing?->item_rule_json['items'] ?? []),
        ];

        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:160'],
            'rule_type' => ['required', Rule::enum(RuleType::class)],
            'priority' => ['required', 'integer', 'min:1', 'max:9999'],
            'is_active' => ['required', 'boolean'],
            'minimum_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'amount_step' => ['nullable', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'stamps_per_step' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'stamps_per_transaction' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'max_stamps_per_transaction' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'rounding' => ['required', Rule::enum(RoundingMode::class)],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date'],
            'items' => ['array'],
            'items.*.code' => ['nullable', 'string', 'max:80'],
            'items.*.name' => ['nullable', 'string', 'max:180'],
            'items.*.stamps' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.basis' => ['required', Rule::in(['line', 'quantity'])],
        ])->validate();

        $ruleType = RuleType::from($validated['rule_type']);

        if ($ruleType->requiresAmountStep()) {
            if (empty($validated['amount_step']) || empty($validated['stamps_per_step'])) {
                throw ValidationException::withMessages([
                    'amount_step' => 'Aturan kelipatan nominal membutuhkan nominal langkah dan stamp per langkah.',
                ]);
            }
        }

        if ($ruleType === RuleType::PerTransaction && empty($validated['stamps_per_transaction'])) {
            throw ValidationException::withMessages([
                'stamps_per_transaction' => 'Aturan per transaksi membutuhkan jumlah stamp.',
            ]);
        }

        $items = $this->normalizedItems($validated['items'] ?? []);

        if ($ruleType === RuleType::ItemBased && $items === []) {
            throw ValidationException::withMessages([
                'items' => 'Aturan berbasis item membutuhkan minimal satu produk atau layanan.',
            ]);
        }

        $validFrom = $this->toUtc($validated['valid_from'] ?? null, $program->timezone);
        $validUntil = $this->toUtc($validated['valid_until'] ?? null, $program->timezone);

        if ($validFrom !== null && $validUntil !== null && $validUntil->lte($validFrom)) {
            throw ValidationException::withMessages([
                'valid_until' => 'Masa berlaku aturan harus setelah tanggal mulai.',
            ]);
        }

        return [
            'name' => trim($validated['name']),
            'rule_type' => $validated['rule_type'],
            'priority' => (int) $validated['priority'],
            'is_active' => (bool) $validated['is_active'],
            'minimum_amount' => $validated['minimum_amount'] ?? null,
            'amount_step' => $ruleType->requiresAmountStep() ? $validated['amount_step'] : null,
            'stamps_per_step' => $ruleType->requiresAmountStep() ? (int) $validated['stamps_per_step'] : null,
            'stamps_per_transaction' => $ruleType === RuleType::PerTransaction
                ? (int) $validated['stamps_per_transaction']
                : null,
            'max_stamps_per_transaction' => isset($validated['max_stamps_per_transaction'])
                ? (int) $validated['max_stamps_per_transaction']
                : null,
            'rounding' => $validated['rounding'],
            'item_rule_json' => $ruleType->requiresItemList() ? ['items' => $items] : null,
            'valid_from' => $validFrom,
            'valid_until' => $validUntil,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function normalizedItems(array $items): array
    {
        $normalized = [];

        foreach ($items as $item) {
            $code = trim((string) ($item['code'] ?? ''));
            $name = trim((string) ($item['name'] ?? ''));

            if ($code === '' && $name === '') {
                continue;
            }

            $normalized[] = [
                'code' => $code === '' ? null : $code,
                'name' => $name === '' ? null : $name,
                'stamps' => max(1, (int) ($item['stamps'] ?? 1)),
                'basis' => ($item['basis'] ?? 'line') === 'quantity' ? 'quantity' : 'line',
            ];
        }

        return $normalized;
    }

    private function lockProgram(LoyaltyProgram $program): LoyaltyProgram
    {
        return LoyaltyProgram::query()
            ->whereKey($program->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * @throws ValidationException
     */
    private function authorizeManage(Business $business, User $actor): void
    {
        Gate::forUser($actor)->authorize('manageLoyalty', $business);
    }

    /**
     * @throws ValidationException
     */
    private function ensureBusinessIsActive(Business $business): void
    {
        if (! $business->isActive()) {
            throw ValidationException::withMessages([
                'business' => 'Usaha belum aktif sehingga program loyalitas belum dapat dikelola.',
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function ensureProgramBelongsToBusiness(Business $business, LoyaltyProgram $program): void
    {
        if ((int) $program->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'program' => 'Program bukan milik usaha ini.',
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function ensureProgramIsMutable(LoyaltyProgram $program): void
    {
        if ($program->isConfigLocked()) {
            throw ValidationException::withMessages([
                'program' => 'Program yang sudah berakhir tidak dapat diubah.',
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function ensureRuleBelongsToProgram(LoyaltyProgram $program, LoyaltyStampRule $rule): void
    {
        if ((int) $rule->loyalty_program_id !== (int) $program->getKey()) {
            throw ValidationException::withMessages([
                'rule' => 'Aturan bukan milik program ini.',
            ]);
        }
    }

    private function toUtc(mixed $value, string $timezone): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return Carbon::instance($value)->utc();
        }

        return Carbon::parse((string) $value, $timezone)->utc();
    }
}
