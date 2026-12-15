<?php

use App\Domain\Platform\Enums\BillingInterval;
use App\Domain\Platform\Enums\PlanFeature;
use App\Domain\Platform\SubscriptionPlanService;
use App\Models\SubscriptionPlan;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public ?int $editingId = null;
    public string $code = '';
    public string $name = '';
    public string $description = '';
    public string $price_amount = '0';
    public string $currency = 'IDR';
    public string $billing_interval = 'monthly';
    public string $trial_days = '14';
    public string $staff_limit = '';
    public string $member_limit = '';
    public string $program_limit = '';
    public string $monthly_transaction_limit = '';
    public array $features = [];
    public bool $is_active = true;
    public bool $is_default = false;
    public string $sort_order = '0';

    public function mount(): void
    {
        $this->ensureSuperAdmin();
    }

    #[Computed]
    public function plans()
    {
        return SubscriptionPlan::query()
            ->withCount('subscriptions')
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function edit(int $planId): void
    {
        $this->ensureSuperAdmin();

        $plan = SubscriptionPlan::query()->findOrFail($planId);

        $this->editingId = $plan->getKey();
        $this->code = $plan->code;
        $this->name = $plan->name;
        $this->description = (string) $plan->description;
        $this->price_amount = (string) $plan->price_amount;
        $this->currency = $plan->currency;
        $this->billing_interval = $plan->billing_interval->value;
        $this->trial_days = (string) $plan->trial_days;
        $this->staff_limit = $plan->staff_limit !== null ? (string) $plan->staff_limit : '';
        $this->member_limit = $plan->member_limit !== null ? (string) $plan->member_limit : '';
        $this->program_limit = $plan->program_limit !== null ? (string) $plan->program_limit : '';
        $this->monthly_transaction_limit = $plan->monthly_transaction_limit !== null ? (string) $plan->monthly_transaction_limit : '';
        $this->features = $plan->featureValues();
        $this->is_active = $plan->is_active;
        $this->is_default = $plan->is_default;
        $this->sort_order = (string) $plan->sort_order;
        $this->resetValidation();
    }

    public function resetForm(): void
    {
        $this->reset([
            'editingId', 'code', 'name', 'description', 'price_amount', 'currency', 'billing_interval',
            'trial_days', 'staff_limit', 'member_limit', 'program_limit', 'monthly_transaction_limit',
            'features', 'is_active', 'is_default', 'sort_order',
        ]);

        $this->currency = 'IDR';
        $this->billing_interval = 'monthly';
        $this->trial_days = '14';
        $this->price_amount = '0';
        $this->sort_order = '0';
        $this->is_active = true;
        $this->resetValidation();
    }

    public function save(SubscriptionPlanService $plans): void
    {
        $this->ensureSuperAdmin();

        $data = [
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description !== '' ? $this->description : null,
            'price_amount' => $this->price_amount,
            'currency' => $this->currency,
            'billing_interval' => $this->billing_interval,
            'trial_days' => (int) $this->trial_days,
            'staff_limit' => $this->staff_limit !== '' ? (int) $this->staff_limit : null,
            'member_limit' => $this->member_limit !== '' ? (int) $this->member_limit : null,
            'program_limit' => $this->program_limit !== '' ? (int) $this->program_limit : null,
            'monthly_transaction_limit' => $this->monthly_transaction_limit !== '' ? (int) $this->monthly_transaction_limit : null,
            'features' => array_values($this->features),
            'is_active' => $this->is_active,
            'is_default' => $this->is_default,
            'sort_order' => (int) $this->sort_order,
        ];

        if ($this->editingId !== null) {
            $plan = SubscriptionPlan::query()->findOrFail($this->editingId);
            $plans->update($plan, Auth::user(), $data);
            session()->flash('status', 'Paket '.$plan->name.' diperbarui.');
        } else {
            $plan = $plans->create(Auth::user(), $data);
            session()->flash('status', 'Paket '.$plan->name.' dibuat.');
        }

        unset($this->plans);
        $this->resetForm();
    }

    public function toggleActive(int $planId, SubscriptionPlanService $plans): void
    {
        $this->ensureSuperAdmin();

        $plan = SubscriptionPlan::query()->findOrFail($planId);
        $plans->setActive($plan, Auth::user(), ! $plan->is_active);

        unset($this->plans);

        session()->flash('status', 'Status paket '.$plan->name.' diperbarui.');
    }

    public function setDefault(int $planId, SubscriptionPlanService $plans): void
    {
        $this->ensureSuperAdmin();

        $plan = SubscriptionPlan::query()->findOrFail($planId);
        $plans->setDefault($plan, Auth::user());

        unset($this->plans);

        session()->flash('status', 'Paket '.$plan->name.' menjadi paket default.');
    }

    private function ensureSuperAdmin(): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                Platform
            </p>
            <flux:heading size="xl" class="mt-1">Paket langganan</flux:heading>
            <flux:subheading>Atur harga, kuota, dan fitur yang tersedia untuk tenant.</flux:subheading>
        </div>

        <flux:button :href="route('platform.dashboard')" wire:navigate icon="arrow-left">
            Dashboard platform
        </flux:button>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-base font-semibold">Daftar paket</h2>
                <span class="text-xs text-neutral-500 dark:text-neutral-400">{{ $this->plans->count() }} paket</span>
            </div>

            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="border-b border-neutral-200 text-xs uppercase tracking-wide text-neutral-500 dark:border-neutral-700 dark:text-neutral-400">
                        <tr>
                            <th class="pb-3 pr-4 font-medium">Paket</th>
                            <th class="pb-3 pr-4 font-medium">Harga</th>
                            <th class="pb-3 pr-4 font-medium">Kuota</th>
                            <th class="pb-3 pr-4 font-medium">Tenant</th>
                            <th class="pb-3 font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                        @forelse ($this->plans as $plan)
                            <tr>
                                <td class="py-3 pr-4">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="font-medium">{{ $plan->name }}</p>
                                        @if ($plan->is_default)
                                            <span class="rounded-full bg-indigo-100 px-2 py-0.5 text-[11px] font-semibold text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300">Default</span>
                                        @endif
                                        @if (! $plan->is_active)
                                            <span class="rounded-full bg-neutral-200 px-2 py-0.5 text-[11px] font-semibold text-neutral-600 dark:bg-neutral-700 dark:text-neutral-300">Nonaktif</span>
                                        @endif
                                    </div>
                                    <p class="text-xs text-neutral-500 dark:text-neutral-400">{{ $plan->code }}</p>
                                </td>
                                <td class="py-3 pr-4 text-neutral-600 dark:text-neutral-300">
                                    {{ $plan->priceLabel() }}<span class="text-xs"> / {{ $plan->billing_interval->label() }}</span>
                                </td>
                                <td class="py-3 pr-4 text-xs text-neutral-600 dark:text-neutral-300">
                                    Staff {{ $plan->staff_limit ?? '∞' }} · Member {{ $plan->member_limit ?? '∞' }}<br>
                                    Program {{ $plan->program_limit ?? '∞' }} · Trx {{ $plan->monthly_transaction_limit ?? '∞' }}
                                </td>
                                <td class="py-3 pr-4 text-neutral-600 dark:text-neutral-300">{{ $plan->subscriptions_count }}</td>
                                <td class="py-3">
                                    <div class="flex flex-wrap gap-2">
                                        <flux:button size="sm" wire:click="edit({{ $plan->id }})">Edit</flux:button>
                                        <flux:button size="sm" variant="ghost" wire:click="toggleActive({{ $plan->id }})">
                                            {{ $plan->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </flux:button>
                                        @if (! $plan->is_default)
                                            <flux:button size="sm" variant="ghost" wire:click="setDefault({{ $plan->id }})" wire:confirm="Jadikan paket ini default untuk tenant baru?">
                                                Jadikan default
                                            </flux:button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-8 text-center text-sm text-neutral-500 dark:text-neutral-400">
                                    Belum ada paket langganan.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-semibold">{{ $editingId ? 'Edit paket' : 'Paket baru' }}</h2>
                @if ($editingId)
                    <flux:button size="sm" variant="ghost" wire:click="resetForm">Batal</flux:button>
                @endif
            </div>

            <form wire:submit="save" class="mt-4 space-y-4">
                <flux:input wire:model="code" label="Kode" placeholder="starter" description="Huruf kecil, angka, dan tanda hubung." required />
                <flux:input wire:model="name" label="Nama paket" required />
                <flux:textarea wire:model="description" label="Deskripsi" rows="2" />

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="price_amount" label="Harga" type="number" step="0.01" min="0" required />
                    <flux:select wire:model="currency" label="Mata uang">
                        @foreach (['IDR', 'USD', 'SGD', 'MYR'] as $currencyOption)
                            <flux:select.option value="{{ $currencyOption }}">{{ $currencyOption }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:select wire:model="billing_interval" label="Interval">
                        @foreach (BillingInterval::cases() as $interval)
                            <flux:select.option value="{{ $interval->value }}">{{ $interval->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="trial_days" label="Hari trial" type="number" min="0" max="365" required />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="staff_limit" label="Kuota staff" type="number" min="0" placeholder="Tanpa batas" />
                    <flux:input wire:model="member_limit" label="Kuota member" type="number" min="0" placeholder="Tanpa batas" />
                    <flux:input wire:model="program_limit" label="Kuota program" type="number" min="0" placeholder="Tanpa batas" />
                    <flux:input wire:model="monthly_transaction_limit" label="Transaksi / periode" type="number" min="0" placeholder="Tanpa batas" />
                </div>

                <fieldset>
                    <legend class="text-sm font-medium">Fitur</legend>
                    <div class="mt-2 grid gap-2 sm:grid-cols-2">
                        @foreach (PlanFeature::cases() as $feature)
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" value="{{ $feature->value }}" wire:model="features" class="rounded border-neutral-300 text-indigo-600 focus:ring-indigo-500">
                                {{ $feature->label() }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="sort_order" label="Urutan" type="number" min="0" max="999" />
                    <div class="flex flex-col justify-end gap-2 pb-1">
                        <flux:checkbox wire:model="is_active" label="Paket aktif" />
                        <flux:checkbox wire:model="is_default" label="Paket default" />
                    </div>
                </div>

                <flux:button variant="primary" type="submit" class="w-full">
                    {{ $editingId ? 'Simpan perubahan' : 'Buat paket' }}
                </flux:button>
            </form>
        </section>
    </div>
</div>
