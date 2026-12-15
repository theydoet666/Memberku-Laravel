<?php

use App\Domain\Rewards\Enums\RewardStatus;
use App\Domain\Rewards\RedemptionService;
use App\Domain\Rewards\RewardService;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Models\Business;
use App\Models\LoyaltyReward;
use App\Models\Membership;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('components.layouts.app')] class extends Component {
    use WithFileUploads;

    public Business $business;
    public LoyaltyReward $reward;
    public bool $canManage = false;
    public bool $canRedeem = false;

    public string $name = '';
    public string $description = '';
    public string $stamp_cost = '';
    public string $stock_quantity = '';
    public string $max_per_member = '';
    public string $active_from = '';
    public string $active_until = '';
    public string $redemption_mode = '';
    public string $terms = '';
    public string $sort_order = '0';

    public $image = null;

    public string $membershipId = '';
    public string $redeemNotes = '';
    public string $actionKey = '';

    public function mount(Business $business, LoyaltyReward $reward, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless((int) $reward->business_id === (int) $business->getKey(), 404);
        abort_unless($context->can(Permission::RewardView), 403);

        $this->business = $business;
        $this->reward = $reward->load([
            'program',
            'redemptions.membership.customer',
            'redemptions.confirmer',
        ]);
        $this->canManage = $context->can(Permission::RewardManage);
        $this->canRedeem = $context->can(Permission::RewardRedeem)
            || $context->can(Permission::RewardManage);
        $this->actionKey = (string) Str::uuid();

        $this->fillFromReward();
    }

    private function fillFromReward(): void
    {
        $timezone = $this->business->timezone;

        $this->name = (string) $this->reward->name;
        $this->description = (string) ($this->reward->description ?? '');
        $this->stamp_cost = (string) $this->reward->stamp_cost;
        $this->stock_quantity = $this->reward->stock_quantity === null ? '' : (string) $this->reward->stock_quantity;
        $this->max_per_member = $this->reward->max_per_member === null ? '' : (string) $this->reward->max_per_member;
        $this->active_from = $this->reward->active_from?->timezone($timezone)->format('Y-m-d\TH:i') ?? '';
        $this->active_until = $this->reward->active_until?->timezone($timezone)->format('Y-m-d\TH:i') ?? '';
        $this->redemption_mode = (string) ($this->reward->redemption_mode?->value ?? '');
        $this->terms = (string) ($this->reward->terms ?? '');
        $this->sort_order = (string) $this->reward->sort_order;
    }

    #[Computed]
    public function imageUrl(): ?string
    {
        if ($this->reward->image_path === null) {
            return null;
        }

        return Storage::disk('public')->url($this->reward->image_path);
    }

    #[Computed]
    public function memberships()
    {
        return Membership::query()
            ->where('business_id', $this->business->getKey())
            ->where('status', 'active')
            ->with('customer')
            ->orderBy('member_number')
            ->limit(300)
            ->get();
    }

    #[Computed]
    public function eligibility(): ?array
    {
        if ($this->membershipId === '') {
            return null;
        }

        $membership = $this->memberships->firstWhere('id', (int) $this->membershipId);

        if ($membership === null) {
            return null;
        }

        $reward = $this->reward->fresh(['program']);

        return app(RedemptionService::class)->eligibility($this->business, $membership, $reward);
    }

    public function save(RewardService $rewards): void
    {
        abort_unless($this->canManage, 403);

        try {
            $this->reward = $rewards->update($this->business, $this->reward, [
                'loyalty_program_id' => $this->reward->loyalty_program_id,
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
            ], Auth::user())->load([
                'program',
                'redemptions.membership.customer',
                'redemptions.confirmer',
            ]);
        } catch (ValidationException $exception) {
            $this->mapErrors($exception);

            return;
        }

        unset($this->eligibility);
        $this->fillFromReward();
        session()->flash('status', 'Reward diperbarui.');
    }

    public function uploadImage(RewardService $rewards): void
    {
        abort_unless($this->canManage, 403);

        $this->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $path = $this->image->store('rewards', 'public');

        try {
            $this->reward = $rewards->update($this->business, $this->reward, [
                'loyalty_program_id' => $this->reward->loyalty_program_id,
                'image_path' => $path,
            ], Auth::user())->load(['program', 'redemptions.membership.customer']);
        } catch (ValidationException $exception) {
            $this->mapErrors($exception);

            return;
        }

        $this->image = null;
        unset($this->imageUrl);
        session()->flash('status', 'Gambar reward diperbarui.');
    }

    public function removeImage(RewardService $rewards): void
    {
        abort_unless($this->canManage, 403);

        $this->reward = $rewards->update($this->business, $this->reward, [
            'loyalty_program_id' => $this->reward->loyalty_program_id,
            'image_path' => null,
        ], Auth::user())->load(['program', 'redemptions.membership.customer']);

        unset($this->imageUrl);
        session()->flash('status', 'Gambar reward dihapus.');
    }

    public function changeStatus(string $status, RewardService $rewards): void
    {
        abort_unless($this->canManage, 403);

        $target = RewardStatus::tryFrom($status);

        if ($target === null) {
            return;
        }

        try {
            $this->reward = $rewards->changeStatus($this->business, $this->reward, $target, Auth::user())
                ->load(['program', 'redemptions.membership.customer', 'redemptions.confirmer']);
        } catch (ValidationException $exception) {
            $this->mapErrors($exception);

            return;
        }

        unset($this->eligibility);
        session()->flash('status', 'Status reward diubah menjadi '.$target->label().'.');
    }

    public function deleteReward(RewardService $rewards): void
    {
        abort_unless($this->canManage, 403);

        try {
            $rewards->delete($this->business, $this->reward, Auth::user());
        } catch (ValidationException $exception) {
            $this->mapErrors($exception);

            return;
        }

        session()->flash('status', 'Reward dihapus.');

        $this->redirectRoute('business.rewards.index', $this->business, navigate: true);
    }

    public function redeemNow(RedemptionService $redemptions): void
    {
        abort_unless($this->canRedeem, 403);

        $membership = $this->memberships->firstWhere('id', (int) $this->membershipId);

        if ($membership === null) {
            $this->addError('membershipId', 'Pilih member terlebih dahulu.');

            return;
        }

        try {
            $redemption = $redemptions->staffRedeem(
                $this->business,
                $membership,
                $this->reward,
                Auth::user(),
                $this->actionKey,
                $this->redeemNotes === '' ? null : $this->redeemNotes,
            );
        } catch (ValidationException $exception) {
            $this->mapErrors($exception);

            return;
        } catch (\Illuminate\Auth\Access\AuthorizationException $exception) {
            abort(403);
        }

        $this->actionKey = (string) Str::uuid();
        session()->flash('status', 'Reward ditukar untuk '.$membership->member_number.'.');

        $this->redirectRoute('business.redemptions.show', [$this->business, $redemption], navigate: true);
    }

    private function mapErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            $target = $field === 'membership' ? 'membershipId' : $field;

            foreach ($messages as $message) {
                $this->addError($target, $message);
            }
        }
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $business->name }} · {{ $reward->program?->name }}
            </p>
            <div class="mt-1 flex flex-wrap items-center gap-3">
                <flux:heading size="xl">{{ $reward->name }}</flux:heading>
                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide {{ match ($reward->status->value) {
                    'active' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
                    'inactive' => 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
                    'ended' => 'bg-neutral-200 text-neutral-600 dark:bg-neutral-700 dark:text-neutral-300',
                    default => 'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
                } }}">
                    {{ $reward->status->label() }}
                </span>
            </div>
            <flux:subheading>
                {{ $reward->stamp_cost }} stamp · stok
                {{ $reward->hasUnlimitedStock() ? 'tanpa batas' : (int) $reward->availableStock() }}
                · ditukar {{ (int) $reward->redeemed_quantity }}×
            </flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('business.rewards.index', $business)" wire:navigate icon="arrow-left">
                Katalog reward
            </flux:button>
            @if ($canRedeem)
                <flux:button :href="route('business.redemptions.index', $business)" wire:navigate icon="qr-code">
                    Penukaran
                </flux:button>
            @endif
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @error('reward')
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
            {{ $message }}
        </div>
    @enderror

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_400px]">
        <div class="space-y-6">
            @if ($canManage)
                <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-base font-semibold">Detail reward</h2>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($reward->status->allowedTransitions() as $status)
                                <flux:button
                                    size="sm"
                                    wire:click="changeStatus('{{ $status->value }}')"
                                    wire:loading.attr="disabled"
                                >
                                    → {{ $status->label() }}
                                </flux:button>
                            @endforeach
                        </div>
                    </div>

                    <form wire:submit="save" class="mt-4 space-y-4">
                        <div>
                            <flux:input wire:model="name" label="Nama reward" required />
                            @error('name')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <flux:textarea wire:model="description" label="Deskripsi" rows="2" />
                        @error('description')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror

                        <div class="grid gap-3 sm:grid-cols-3">
                            <div>
                                <flux:input wire:model="stamp_cost" type="number" min="1" label="Biaya stamp" required />
                                @error('stamp_cost')
                                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <flux:input wire:model="stock_quantity" type="number" min="0" label="Stok" />
                                @error('stock_quantity')
                                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <flux:input wire:model="max_per_member" type="number" min="1" label="Limit/member" />
                                @error('max_per_member')
                                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <flux:input wire:model="active_from" type="datetime-local" label="Mulai" />
                                @error('active_from')
                                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <flux:input wire:model="active_until" type="datetime-local" label="Selesai" />
                                @error('active_until')
                                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <flux:select wire:model="redemption_mode" label="Mode penukaran">
                                    <flux:select.option value="">Ikuti program ({{ $reward->program?->accumulation_mode->label() }})</flux:select.option>
                                    <flux:select.option value="deduct_cost">Potong sesuai biaya</flux:select.option>
                                    <flux:select.option value="reset_on_reward">Reset seluruh saldo</flux:select.option>
                                </flux:select>
                                @error('redemption_mode')
                                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <flux:input wire:model="sort_order" type="number" min="0" label="Urutan katalog" />
                                @error('sort_order')
                                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <flux:textarea wire:model="terms" label="Instruksi penukaran" rows="2" />
                        @error('terms')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror

                        <div class="flex flex-wrap gap-2">
                            <flux:button type="submit" variant="primary" wire:loading.attr="disabled">
                                Simpan perubahan
                            </flux:button>

                            @if ($reward->isDraft() && $reward->redemptions->isEmpty())
                                <flux:button
                                    type="button"
                                    variant="danger"
                                    wire:click="deleteReward"
                                    wire:confirm="Hapus draf reward ini?"
                                >
                                    Hapus
                                </flux:button>
                            @endif
                        </div>
                    </form>
                </section>

                <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                    <h2 class="text-base font-semibold">Gambar reward</h2>

                    <div class="mt-4 flex flex-wrap items-center gap-4">
                        @if ($this->imageUrl)
                            <img src="{{ $this->imageUrl }}" alt="{{ $reward->name }}" class="h-24 w-24 rounded-lg object-cover" />
                        @else
                            <div class="flex h-24 w-24 items-center justify-center rounded-lg bg-neutral-100 text-neutral-400 dark:bg-neutral-800">
                                <flux:icon.photo class="size-8" />
                            </div>
                        @endif

                        <div class="flex-1 space-y-2">
                            <input type="file" wire:model="image" accept="image/*" class="block w-full text-sm" />
                            @error('image')
                                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                            <div class="flex flex-wrap gap-2">
                                <flux:button size="sm" wire:click="uploadImage" wire:loading.attr="disabled">
                                    Unggah gambar
                                </flux:button>
                                @if ($reward->image_path)
                                    <flux:button size="sm" variant="danger" wire:click="removeImage">
                                        Hapus gambar
                                    </flux:button>
                                @endif
                            </div>
                        </div>
                    </div>
                </section>
            @else
                <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                    <h2 class="text-base font-semibold">Detail reward</h2>
                    <dl class="mt-4 space-y-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-neutral-500">Biaya stamp</dt><dd>{{ $reward->stamp_cost }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-neutral-500">Stok</dt><dd>{{ $reward->hasUnlimitedStock() ? 'Tanpa batas' : (int) $reward->availableStock() }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-neutral-500">Limit per member</dt><dd>{{ $reward->max_per_member ?? 'Tanpa batas' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-neutral-500">Mode</dt><dd>{{ $reward->effectiveMode()->label() }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-neutral-500">Periode</dt><dd>{{ $reward->active_from?->format('d M Y H:i') ?? 'kapan saja' }} – {{ $reward->active_until?->format('d M Y H:i') ?? 'tanpa batas' }}</dd></div>
                    </dl>
                    @if ($reward->terms)
                        <p class="mt-4 whitespace-pre-line text-sm text-neutral-600 dark:text-neutral-300">{{ $reward->terms }}</p>
                    @endif
                </section>
            @endif

            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Riwayat penukaran</h2>

                <div class="mt-4 divide-y divide-neutral-200 dark:divide-neutral-700">
                    @forelse ($reward->redemptions as $redemption)
                        <div class="flex flex-wrap items-center justify-between gap-3 py-3" wire:key="redemption-{{ $redemption->id }}">
                            <div>
                                <a href="{{ route('business.redemptions.show', [$business, $redemption]) }}" wire:navigate class="font-mono text-sm font-medium hover:underline">
                                    {{ $redemption->redemption_number }}
                                </a>
                                <p class="text-xs text-neutral-500 dark:text-neutral-400">
                                    {{ $redemption->membership?->member_number }} · {{ $redemption->membership?->customer?->name }}
                                    · {{ $redemption->requested_at->format('d M Y H:i') }}
                                </p>
                            </div>
                            <div class="text-right text-xs">
                                <p class="font-semibold">{{ $redemption->status->label() }}</p>
                                <p class="text-neutral-500 dark:text-neutral-400">{{ $redemption->stamps_charged }} stamp</p>
                            </div>
                        </div>
                    @empty
                        <p class="py-4 text-sm text-neutral-500 dark:text-neutral-400">Belum ada penukaran untuk reward ini.</p>
                    @endforelse
                </div>
            </section>
        </div>

        <aside class="space-y-6">
            @if ($canRedeem)
                <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                    <h2 class="text-base font-semibold">Tukar untuk member</h2>
                    <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                        Penukaran langsung memotong stamp dan stok. Pastikan member sudah hadir.
                    </p>

                    <div class="mt-4 space-y-4">
                        <div>
                            <flux:select wire:model.live="membershipId" label="Member">
                                <option value="">Pilih member</option>
                                @foreach ($this->memberships as $membership)
                                    <flux:select.option value="{{ $membership->id }}">
                                        {{ $membership->member_number }} — {{ $membership->customer?->name }}
                                    </flux:select.option>
                                @endforeach
                            </flux:select>
                            @error('membershipId')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                            @error('reward')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        @if ($this->eligibility)
                            @php($eligibility = $this->eligibility)
                            <div class="rounded-lg border px-3 py-2 text-sm {{ $eligibility['eligible'] ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200' : 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200' }}">
                                <p class="font-semibold">
                                    {{ $eligibility['eligible'] ? 'Memenuhi syarat' : 'Belum memenuhi syarat' }}
                                </p>
                                <p class="mt-1 text-xs">
                                    Saldo {{ $eligibility['balance'] }} stamp · butuh {{ $eligibility['stamp_cost'] }}
                                    · akan memotong {{ $eligibility['stamps_to_charge'] }}
                                    · mode {{ $eligibility['mode']->label() }}
                                </p>
                                <p class="text-xs">
                                    Stok {{ $eligibility['remaining_stock'] === null ? 'tanpa batas' : $eligibility['remaining_stock'] }}
                                    · kuota {{ $eligibility['remaining_quota'] === null ? 'tanpa batas' : $eligibility['remaining_quota'] }}
                                </p>
                                @if (! $eligibility['eligible'])
                                    <ul class="mt-2 list-disc space-y-0.5 pl-4 text-xs">
                                        @foreach ($eligibility['reasons'] as $reason)
                                            <li>{{ $reason }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endif

                        <flux:textarea wire:model="redeemNotes" label="Catatan (opsional)" rows="2" />

                        <flux:button
                            variant="primary"
                            class="w-full"
                            wire:click="redeemNow"
                            wire:loading.attr="disabled"
                            :disabled="! $this->eligibility || ! $this->eligibility['eligible']"
                        >
                            Tukar sekarang
                        </flux:button>
                    </div>
                </section>
            @endif

            <section class="rounded-xl border border-neutral-200 bg-white p-6 text-sm dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Mode penukaran</h2>
                <p class="mt-2 font-medium">{{ $reward->effectiveMode()->label() }}</p>
                <p class="mt-1 text-neutral-500 dark:text-neutral-400">{{ $reward->effectiveMode()->description() }}</p>
                @if ($reward->terms)
                    <h3 class="mt-4 text-xs font-semibold uppercase tracking-wide text-neutral-500">Instruksi</h3>
                    <p class="mt-1 whitespace-pre-line text-neutral-600 dark:text-neutral-300">{{ $reward->terms }}</p>
                @endif
            </section>
        </aside>
    </div>
</div>
