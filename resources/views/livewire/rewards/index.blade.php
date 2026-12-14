<?php

use App\Domain\Rewards\Enums\RewardStatus;
use App\Domain\Rewards\RewardService;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Models\Business;
use App\Models\LoyaltyReward;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Business $business;
    public bool $canManage = false;
    public bool $canRedeem = false;

    public string $loyalty_program_id = '';
    public string $name = '';
    public string $description = '';
    public string $stamp_cost = '5';
    public string $stock_quantity = '';
    public string $max_per_member = '';
    public string $active_from = '';
    public string $active_until = '';
    public string $redemption_mode = '';
    public string $terms = '';
    public string $sort_order = '0';

    public function mount(Business $business, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless($context->can(Permission::RewardView), 403);

        $this->business = $business;
        $this->canManage = $context->can(Permission::RewardManage);
        $this->canRedeem = $context->can(Permission::RewardRedeem)
            || $context->can(Permission::RewardManage);
    }

    #[Computed]
    public function programs()
    {
        return $this->business->loyaltyPrograms()
            ->where('status', '!=', 'ended')
            ->orderBy('priority')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function rewards()
    {
        return $this->business->loyaltyRewards()
            ->with('program')
            ->withCount('redemptions')
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'draft' THEN 1 WHEN 'inactive' THEN 2 ELSE 3 END")
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    public function createReward(RewardService $rewards): void
    {
        abort_unless($this->canManage, 403);

        try {
            $reward = $rewards->create($this->business, [
                'loyalty_program_id' => $this->loyalty_program_id,
                'name' => $this->name,
                'description' => $this->description === '' ? null : $this->description,
                'stamp_cost' => $this->stamp_cost,
                'stock_quantity' => $this->stock_quantity === '' ? null : $this->stock_quantity,
                'max_per_member' => $this->max_per_member === '' ? null : $this->max_per_member,
                'active_from' => $this->active_from === '' ? null : $this->active_from,
                'active_until' => $this->active_until === '' ? null : $this->active_until,
                'redemption_mode' => $this->redemption_mode === '' ? null : $this->redemption_mode,
                'terms' => $this->terms === '' ? null : $this->terms,
                'sort_order' => $this->sort_order,
            ], Auth::user());
        } catch (ValidationException $exception) {
            $this->mapValidationErrors($exception);

            return;
        }

        session()->flash('status', 'Reward "'.$reward->name.'" dibuat sebagai draf.');

        $this->redirectRoute('business.rewards.show', [$this->business, $reward], navigate: true);
    }

    public function deleteReward(int $rewardId, RewardService $rewards): void
    {
        abort_unless($this->canManage, 403);

        $reward = $this->business->loyaltyRewards()->whereKey($rewardId)->firstOrFail();

        try {
            $rewards->delete($this->business, $reward, Auth::user());
        } catch (ValidationException $exception) {
            $this->mapValidationErrors($exception);

            return;
        }

        unset($this->rewards);

        session()->flash('status', 'Draf reward dihapus.');
    }

    public function statusOptions(): array
    {
        return RewardStatus::cases();
    }

    public function imageUrl(?LoyaltyReward $reward): ?string
    {
        if ($reward?->image_path === null) {
            return null;
        }

        return Storage::disk('public')->url($reward->image_path);
    }

    private function mapValidationErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $this->addError($field, $message);
            }
        }
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $business->name }}
            </p>
            <flux:heading size="xl" class="mt-1">Reward & penukaran</flux:heading>
            <flux:subheading>Atur katalog reward yang dapat ditukar member dengan stamp.</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($canRedeem)
                <flux:button :href="route('business.redemptions.index', $business)" wire:navigate icon="qr-code">
                    Penukaran
                </flux:button>
            @endif
            <flux:button :href="route('business.loyalty.index', $business)" wire:navigate icon="star">
                Program loyalitas
            </flux:button>
            <flux:button :href="route('business.dashboard', $business)" wire:navigate icon="arrow-left">
                Dashboard
            </flux:button>
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_400px]">
        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-base font-semibold">Katalog reward</h2>
                <span class="text-xs text-neutral-500 dark:text-neutral-400">{{ $this->rewards->count() }} reward</span>
            </div>

            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                @forelse ($this->rewards as $reward)
                    <article class="flex gap-3 rounded-lg border border-neutral-200 p-3 dark:border-neutral-700" wire:key="reward-{{ $reward->id }}">
                        @if ($reward->image_path)
                            <img src="{{ $this->imageUrl($reward) }}" alt="{{ $reward->name }}" class="h-16 w-16 shrink-0 rounded-md object-cover" />
                        @else
                            <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-md bg-neutral-100 text-neutral-400 dark:bg-neutral-800">
                                <flux:icon.gift class="size-6" />
                            </div>
                        @endif

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('business.rewards.show', [$business, $reward]) }}" wire:navigate class="truncate text-sm font-medium hover:underline">
                                    {{ $reward->name }}
                                </a>
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide {{ match ($reward->status->value) {
                                    'active' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
                                    'inactive' => 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
                                    'ended' => 'bg-neutral-200 text-neutral-600 dark:bg-neutral-700 dark:text-neutral-300',
                                    default => 'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
                                } }}">
                                    {{ $reward->status->label() }}
                                </span>
                            </div>
                            <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">
                                {{ $reward->stamp_cost }} stamp · {{ $reward->program?->name ?? 'Program dihapus' }}
                            </p>
                            <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">
                                Stok: {{ $reward->hasUnlimitedStock() ? 'tanpa batas' : (int) $reward->availableStock() }}
                                · Ditukar {{ (int) $reward->redeemed_quantity }}×
                                @if ($reward->max_per_member !== null)
                                    · Limit {{ $reward->max_per_member }}/member
                                @endif
                            </p>
                        </div>
                    </article>
                @empty
                    <p class="py-4 text-sm text-neutral-500 dark:text-neutral-400 sm:col-span-2">
                        Belum ada reward. Buat reward pertama untuk mulai menukar stamp.
                    </p>
                @endforelse
            </div>
        </section>

        @if ($canManage)
            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Reward baru</h2>
                <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                    Reward dibuat sebagai draf. Aktifkan setelah program loyalitas aktif.
                </p>

                @if ($this->programs->isEmpty())
                    <p class="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-200">
                        Belum ada program loyalitas aktif/draf. Buat program terlebih dahulu.
                    </p>
                @endif

                <form wire:submit="createReward" class="mt-4 space-y-4">
                    <flux:select wire:model="loyalty_program_id" label="Program loyalitas" required>
                        <option value="">Pilih program</option>
                        @foreach ($this->programs as $program)
                            <flux:select.option value="{{ $program->id }}">{{ $program->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    @error('loyalty_program_id')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror

                    <flux:input wire:model="name" label="Nama reward" required placeholder="Kopi gratis" />
                    @error('name')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror

                    <flux:textarea wire:model="description" label="Deskripsi" rows="2" />
                    @error('description')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <flux:input wire:model="stamp_cost" type="number" min="1" label="Biaya stamp" required />
                            @error('stamp_cost')
                                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <flux:input wire:model="stock_quantity" type="number" min="0" label="Stok (kosong = tanpa batas)" />
                            @error('stock_quantity')
                                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <flux:input wire:model="max_per_member" type="number" min="1" label="Limit per member (opsional)" />
                            @error('max_per_member')
                                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <flux:input wire:model="sort_order" type="number" min="0" label="Urutan katalog" />
                            @error('sort_order')
                                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <flux:input wire:model="active_from" type="datetime-local" label="Mulai (opsional)" />
                            @error('active_from')
                                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <flux:input wire:model="active_until" type="datetime-local" label="Selesai (opsional)" />
                            @error('active_until')
                                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div>
                        <flux:select wire:model="redemption_mode" label="Mode penukaran">
                            <flux:select.option value="">Ikuti program</flux:select.option>
                            <flux:select.option value="deduct_cost">Potong sesuai biaya</flux:select.option>
                            <flux:select.option value="reset_on_reward">Reset seluruh saldo</flux:select.option>
                        </flux:select>
                        @error('redemption_mode')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <flux:textarea wire:model="terms" label="Instruksi penukaran (opsional)" rows="2" />
                    @error('terms')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror

                    @error('business')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                    @error('reward')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror

                    <flux:button
                        type="submit"
                        variant="primary"
                        icon="plus"
                        class="w-full"
                        wire:loading.attr="disabled"
                        :disabled="$this->programs->isEmpty()"
                    >
                        Buat draf reward
                    </flux:button>
                </form>
            </section>
        @endif
    </div>
</div>
