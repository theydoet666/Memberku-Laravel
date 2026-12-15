<?php

namespace App\Domain\Rewards;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Loyalty\Enums\AccumulationMode;
use App\Domain\Loyalty\Enums\ProgramStatus;
use App\Domain\Rewards\Enums\RewardStatus;
use App\Models\Business;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RewardService
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Business $business, array $data, User $actor): LoyaltyReward
    {
        $this->authorizeManage($business, $actor);
        $this->ensureBusinessIsActive($business);

        $program = $this->resolveProgram($business, $data);
        $attributes = $this->validatedAttributes($business, $program, $data);

        return DB::transaction(function () use ($business, $program, $attributes, $actor): LoyaltyReward {
            $reward = LoyaltyReward::create([
                ...$attributes,
                'business_id' => $business->getKey(),
                'loyalty_program_id' => $program->getKey(),
                'redeemed_quantity' => 0,
                'status' => RewardStatus::Draft->value,
            ]);

            $this->logger->log('reward.created', $actor, $business, $reward, [
                'reward_id' => $reward->getKey(),
                'program_id' => $program->getKey(),
                'name' => $reward->name,
                'stamp_cost' => $reward->stamp_cost,
            ]);

            return $reward->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Business $business, LoyaltyReward $reward, array $data, User $actor): LoyaltyReward
    {
        $this->authorizeManage($business, $actor);
        $this->ensureRewardBelongsToBusiness($business, $reward);

        if ($reward->isEnded()) {
            throw ValidationException::withMessages([
                'reward' => 'Reward yang sudah berakhir tidak dapat diubah.',
            ]);
        }

        $program = $this->resolveProgram($business, [
            'loyalty_program_id' => $data['loyalty_program_id'] ?? $reward->loyalty_program_id,
        ]);

        $attributes = $this->validatedAttributes($business, $program, $data, $reward);

        return DB::transaction(function () use ($business, $reward, $program, $attributes, $actor): LoyaltyReward {
            $locked = LoyaltyReward::query()
                ->whereKey($reward->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isEnded()) {
                throw ValidationException::withMessages([
                    'reward' => 'Reward yang sudah berakhir tidak dapat diubah.',
                ]);
            }

            $locked->forceFill([
                ...$attributes,
                'loyalty_program_id' => $program->getKey(),
            ])->save();

            $this->logger->log('reward.updated', $actor, $business, $locked, [
                'reward_id' => $locked->getKey(),
                'program_id' => $program->getKey(),
                'name' => $locked->name,
                'stamp_cost' => $locked->stamp_cost,
            ]);

            return $locked->refresh();
        });
    }

    public function changeStatus(
        Business $business,
        LoyaltyReward $reward,
        RewardStatus $target,
        User $actor,
    ): LoyaltyReward {
        $this->authorizeManage($business, $actor);
        $this->ensureRewardBelongsToBusiness($business, $reward);
        $this->ensureBusinessIsActive($business);

        if ($reward->status === $target) {
            return $reward;
        }

        if (! $reward->status->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => 'Status reward tidak dapat diubah dari '
                    .$reward->status->label().' ke '.$target->label().'.',
            ]);
        }

        if ($target === RewardStatus::Active) {
            $this->ensureRewardCanActivate($reward);
        }

        return DB::transaction(function () use ($business, $reward, $target, $actor): LoyaltyReward {
            $locked = LoyaltyReward::query()
                ->whereKey($reward->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === $target) {
                return $locked;
            }

            if (! $locked->status->canTransitionTo($target)) {
                throw ValidationException::withMessages([
                    'status' => 'Status reward sudah berubah. Muat ulang halaman dan coba lagi.',
                ]);
            }

            if ($target === RewardStatus::Active) {
                $this->ensureRewardCanActivate($locked);
            }

            $previous = $locked->status;

            $locked->forceFill(['status' => $target->value])->save();

            $this->logger->log('reward.status_changed', $actor, $business, $locked, [
                'reward_id' => $locked->getKey(),
                'from' => $previous->value,
                'to' => $target->value,
            ]);

            return $locked->refresh();
        });
    }

    public function delete(Business $business, LoyaltyReward $reward, User $actor): void
    {
        $this->authorizeManage($business, $actor);
        $this->ensureRewardBelongsToBusiness($business, $reward);

        DB::transaction(function () use ($business, $reward, $actor): void {
            $locked = LoyaltyReward::query()
                ->whereKey($reward->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'reward' => 'Hanya reward draf yang dapat dihapus. Akhiri reward untuk menyimpan histori.',
                ]);
            }

            if ($locked->redemptions()->exists()) {
                throw ValidationException::withMessages([
                    'reward' => 'Reward yang memiliki riwayat penukaran tidak dapat dihapus.',
                ]);
            }

            $locked->delete();

            $this->logger->log('reward.deleted', $actor, $business, null, [
                'reward_id' => $locked->getKey(),
                'name' => $locked->name,
            ]);
        });
    }

    private function resolveProgram(Business $business, array $data): LoyaltyProgram
    {
        $programId = $data['loyalty_program_id'] ?? null;

        $validated = Validator::make(['loyalty_program_id' => $programId], [
            'loyalty_program_id' => ['required', 'integer'],
        ])->validate();

        $program = LoyaltyProgram::query()
            ->where('business_id', $business->getKey())
            ->whereKey($validated['loyalty_program_id'])
            ->first();

        if ($program === null) {
            throw ValidationException::withMessages([
                'loyalty_program_id' => 'Program loyalitas tidak ditemukan pada usaha ini.',
            ]);
        }

        if ($program->status === ProgramStatus::Ended) {
            throw ValidationException::withMessages([
                'loyalty_program_id' => 'Program yang sudah berakhir tidak dapat memiliki reward baru.',
            ]);
        }

        return $program;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validatedAttributes(
        Business $business,
        LoyaltyProgram $program,
        array $data,
        ?LoyaltyReward $existing = null,
    ): array {
        $input = [
            'name' => $data['name'] ?? $existing?->name,
            'description' => array_key_exists('description', $data)
                ? $data['description']
                : $existing?->description,
            'image_path' => array_key_exists('image_path', $data)
                ? $data['image_path']
                : $existing?->image_path,
            'stamp_cost' => $data['stamp_cost'] ?? $existing?->stamp_cost,
            'stock_quantity' => array_key_exists('stock_quantity', $data)
                ? $data['stock_quantity']
                : $existing?->stock_quantity,
            'max_per_member' => array_key_exists('max_per_member', $data)
                ? $data['max_per_member']
                : $existing?->max_per_member,
            'active_from' => array_key_exists('active_from', $data)
                ? $data['active_from']
                : $existing?->active_from?->toIso8601String(),
            'active_until' => array_key_exists('active_until', $data)
                ? $data['active_until']
                : $existing?->active_until?->toIso8601String(),
            'redemption_mode' => array_key_exists('redemption_mode', $data)
                ? $data['redemption_mode']
                : $existing?->redemption_mode?->value,
            'terms' => array_key_exists('terms', $data)
                ? $data['terms']
                : $existing?->terms,
            'sort_order' => $data['sort_order'] ?? $existing?->sort_order ?? 0,
        ];

        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'image_path' => [
                'nullable',
                'string',
                'max:500',
                'not_regex:/\.\./',
                'not_regex:/^[\/\\\\]/',
            ],
            'stamp_cost' => ['required', 'integer', 'min:1', 'max:1000000'],
            'stock_quantity' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'max_per_member' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'active_from' => ['nullable', 'date'],
            'active_until' => ['nullable', 'date'],
            'redemption_mode' => ['nullable', Rule::enum(AccumulationMode::class)],
            'terms' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ])->validate();

        $activeFrom = $this->toUtc($validated['active_from'] ?? null, $business->timezone);
        $activeUntil = $this->toUtc($validated['active_until'] ?? null, $business->timezone);

        if ($activeFrom !== null && $activeUntil !== null && $activeUntil->lte($activeFrom)) {
            throw ValidationException::withMessages([
                'active_until' => 'Batas akhir harus setelah waktu mulai.',
            ]);
        }

        $stock = isset($validated['stock_quantity']) ? (int) $validated['stock_quantity'] : null;
        $redeemed = (int) ($existing?->redeemed_quantity ?? 0);

        if ($stock !== null && $stock < $redeemed) {
            throw ValidationException::withMessages([
                'stock_quantity' => 'Stok tidak boleh lebih kecil dari jumlah yang sudah ditukar ('.$redeemed.').',
            ]);
        }

        return [
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'image_path' => $validated['image_path'] ?? null,
            'stamp_cost' => (int) $validated['stamp_cost'],
            'stock_quantity' => $stock,
            'max_per_member' => isset($validated['max_per_member'])
                ? (int) $validated['max_per_member']
                : null,
            'active_from' => $activeFrom,
            'active_until' => $activeUntil,
            'redemption_mode' => $validated['redemption_mode'] ?? null,
            'terms' => $validated['terms'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ];
    }

    private function ensureRewardCanActivate(LoyaltyReward $reward): void
    {
        $program = $reward->program()->first();

        if ($program === null || $program->status !== ProgramStatus::Active) {
            throw ValidationException::withMessages([
                'status' => 'Reward hanya dapat diaktifkan bila program loyalitasnya aktif.',
            ]);
        }

        if ($reward->active_until !== null && $reward->active_until->isPast()) {
            throw ValidationException::withMessages([
                'status' => 'Periode reward sudah berakhir dan tidak dapat diaktifkan.',
            ]);
        }

        if ($reward->isSoldOut() && $reward->status !== RewardStatus::Active) {
            throw ValidationException::withMessages([
                'status' => 'Stok reward sudah habis. Tambahkan stok sebelum mengaktifkan.',
            ]);
        }
    }

    private function toUtc(?string $value, string $timezone): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse($value, $timezone)->utc();
    }

    private function authorizeManage(Business $business, User $actor): void
    {
        Gate::forUser($actor)->authorize('manageRewards', $business);
    }

    private function ensureBusinessIsActive(Business $business): void
    {
        if (! $business->isActive()) {
            throw ValidationException::withMessages([
                'business' => 'Usaha belum aktif sehingga reward belum dapat diproses.',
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
}
