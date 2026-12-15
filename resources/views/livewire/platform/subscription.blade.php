<?php

use App\Domain\Platform\Enums\SubscriptionStatus;
use App\Domain\Platform\SubscriptionService;
use App\Domain\Platform\SubscriptionUsage;
use App\Domain\Platform\SubscriptionUsageService;
use App\Models\BusinessSubscription;
use App\Models\SubscriptionPlan;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public BusinessSubscription $subscription;
    public string $planId = '';
    public string $statusReason = '';
    public string $billingProvider = '';
    public string $externalCustomerId = '';
    public string $externalSubscriptionId = '';
    public string $billingNotes = '';

    public function mount(BusinessSubscription $subscription): void
    {
        $this->ensureSuperAdmin();

        $this->subscription = $subscription->load(['business', 'plan']);
        $this->planId = (string) $subscription->subscription_plan_id;
        $this->billingProvider = (string) $subscription->billing_provider;
        $this->externalCustomerId = (string) $subscription->external_customer_id;
        $this->externalSubscriptionId = (string) $subscription->external_subscription_id;
        $this->billingNotes = (string) $subscription->billing_notes;
    }

    #[Computed]
    public function plans()
    {
        return SubscriptionPlan::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function usage(): SubscriptionUsage
    {
        return app(SubscriptionUsageService::class)->snapshot($this->subscription->business);
    }

    #[Computed]
    public function events()
    {
        return $this->subscription->events()->with('actor')->limit(50)->get();
    }

    public function changePlan(SubscriptionService $subscriptions): void
    {
        $this->ensureSuperAdmin();

        $this->validate(['planId' => ['required', 'integer']]);

        $plan = SubscriptionPlan::query()->findOrFail((int) $this->planId);
        $subscriptions->changePlan($this->subscription, $plan, Auth::user());

        $this->refreshSubscription();
        session()->flash('status', 'Paket diubah menjadi '.$plan->name.'.');
    }

    public function changeStatus(string $status, SubscriptionService $subscriptions): void
    {
        $this->ensureSuperAdmin();

        $target = SubscriptionStatus::tryFrom($status);

        if ($target === null) {
            $this->addError('status', 'Status langganan tidak dikenal.');

            return;
        }

        $subscriptions->changeStatus(
            $this->subscription,
            $target,
            Auth::user(),
            $this->statusReason !== '' ? $this->statusReason : null,
        );

        $this->statusReason = '';
        $this->refreshSubscription();
        session()->flash('status', 'Status langganan diubah menjadi '.$target->label().'.');
    }

    public function renew(SubscriptionService $subscriptions): void
    {
        $this->ensureSuperAdmin();

        $subscriptions->renew($this->subscription, Auth::user());

        $this->refreshSubscription();
        session()->flash('status', 'Langganan diperpanjang untuk periode baru.');
    }

    public function scheduleCancellation(SubscriptionService $subscriptions): void
    {
        $this->ensureSuperAdmin();

        $subscriptions->scheduleCancellation($this->subscription, Auth::user());

        $this->refreshSubscription();
        session()->flash('status', 'Pembatalan dijadwalkan pada akhir periode.');
    }

    public function clearCancellation(SubscriptionService $subscriptions): void
    {
        $this->ensureSuperAdmin();

        $subscriptions->clearScheduledCancellation($this->subscription, Auth::user());

        $this->refreshSubscription();
        session()->flash('status', 'Jadwal pembatalan dibatalkan.');
    }

    public function saveBilling(SubscriptionService $subscriptions): void
    {
        $this->ensureSuperAdmin();

        $this->validate([
            'billingProvider' => ['nullable', 'string', 'max:40'],
            'externalCustomerId' => ['nullable', 'string', 'max:190'],
            'externalSubscriptionId' => ['nullable', 'string', 'max:190'],
            'billingNotes' => ['nullable', 'string', 'max:2000'],
        ]);

        $subscriptions->updateBillingDetails($this->subscription, Auth::user(), [
            'billing_provider' => $this->billingProvider !== '' ? $this->billingProvider : null,
            'external_customer_id' => $this->externalCustomerId !== '' ? $this->externalCustomerId : null,
            'external_subscription_id' => $this->externalSubscriptionId !== '' ? $this->externalSubscriptionId : null,
            'billing_notes' => $this->billingNotes !== '' ? $this->billingNotes : null,
        ]);

        $this->refreshSubscription();
        session()->flash('status', 'Referensi billing disimpan.');
    }

    private function refreshSubscription(): void
    {
        $this->subscription->refresh()->load(['business', 'plan']);
        unset($this->usage, $this->events);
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
                Platform · Langganan
            </p>
            <flux:heading size="xl" class="mt-1">{{ $subscription->business?->name }}</flux:heading>
            <flux:subheading>
                {{ $subscription->business?->slug }} · dibuat {{ $subscription->created_at?->format('d M Y') }}
            </flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('platform.usage')" wire:navigate>Penggunaan</flux:button>
            <flux:button :href="route('platform.subscriptions')" wire:navigate icon="arrow-left">Daftar langganan</flux:button>
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @error('plan')
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
            {{ $message }}
        </div>
    @enderror

    @error('status')
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
            {{ $message }}
        </div>
    @enderror

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
            <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Status</p>
            <p class="mt-2 text-lg font-semibold">{{ $subscription->status->label() }}</p>
            <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">{{ $subscription->status->description() }}</p>
        </section>
        <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
            <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Paket</p>
            <p class="mt-2 text-lg font-semibold">{{ $subscription->plan?->name ?? '—' }}</p>
            <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">{{ $subscription->plan?->priceLabel() }} / {{ $subscription->plan?->billing_interval->label() }}</p>
        </section>
        <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
            <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Periode</p>
            <p class="mt-2 text-lg font-semibold">{{ $subscription->current_period_start?->format('d M') ?? '—' }} – {{ $subscription->current_period_end?->format('d M Y') ?? '—' }}</p>
            <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">{{ $subscription->cancel_at_period_end ? 'Berakhir sesuai jadwal' : 'Perpanjangan manual' }}</p>
        </section>
        <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
            <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Masa tenggang</p>
            <p class="mt-2 text-lg font-semibold">{{ $subscription->grace_ends_at?->format('d M Y H:i') ?? '—' }}</p>
            <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">Trial berakhir {{ $subscription->trial_ends_at?->format('d M Y') ?? '—' }}</p>
        </section>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <h2 class="text-base font-semibold">Ubah paket</h2>
            <form wire:submit="changePlan" class="mt-4 flex flex-wrap items-end gap-3">
                <div class="min-w-[220px] flex-1">
                    <flux:select wire:model="planId" label="Paket">
                        @foreach ($this->plans as $plan)
                            <flux:select.option value="{{ $plan->id }}">{{ $plan->name }} · {{ $plan->priceLabel() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <flux:button variant="primary" type="submit">Simpan paket</flux:button>
            </form>

            <h2 class="mt-6 text-base font-semibold">Aksi status</h2>
            <div class="mt-3">
                <flux:textarea wire:model="statusReason" label="Alasan perubahan status (opsional)" rows="2" placeholder="Contoh: pembayaran manual dikonfirmasi." />
            </div>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($subscription->status->allowedTransitions() as $target)
                    <flux:button size="sm" wire:click="changeStatus('{{ $target->value }}')" wire:confirm="Ubah status langganan menjadi {{ $target->label() }}?">
                        {{ $target->label() }}
                    </flux:button>
                @endforeach

                <flux:button size="sm" variant="primary" wire:click="renew" wire:confirm="Mulai periode baru dan aktifkan langganan?">
                    Perpanjang periode
                </flux:button>

                @if ($subscription->cancel_at_period_end)
                    <flux:button size="sm" variant="ghost" wire:click="clearCancellation">Batalkan jadwal pembatalan</flux:button>
                @else
                    <flux:button size="sm" variant="ghost" wire:click="scheduleCancellation" wire:confirm="Jadwalkan pembatalan pada akhir periode?">
                        Jadwalkan pembatalan
                    </flux:button>
                @endif
            </div>
        </section>

        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <h2 class="text-base font-semibold">Pemakaian</h2>
            <div class="mt-4 space-y-3">
                @foreach ($this->usage->entries() as $entry)
                    <div>
                        <div class="flex items-center justify-between text-sm">
                            <span>{{ $entry['metric']->label() }}</span>
                            <span class="text-neutral-600 dark:text-neutral-300">
                                {{ number_format($entry['used']) }}{{ $entry['limit'] !== null ? ' / '.number_format($entry['limit']) : ' · tanpa batas' }}
                            </span>
                        </div>
                        @if ($entry['percent'] !== null)
                            <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-neutral-200 dark:bg-neutral-700">
                                <div class="h-full rounded-full {{ $entry['at_limit'] ? 'bg-red-500' : ($entry['percent'] >= 80 ? 'bg-amber-500' : 'bg-emerald-500') }}"
                                    style="width: {{ min(100, $entry['percent']) }}%"></div>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <h2 class="text-base font-semibold">Referensi billing</h2>
        <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">
            Provider pembayaran belum dipilih. Isi referensi manual dari proses penagihan yang disepakati; jangan menyimpan API key di kolom ini.
        </p>

        <form wire:submit="saveBilling" class="mt-4 grid gap-4 sm:grid-cols-2">
            <flux:input wire:model="billingProvider" label="Provider (opsional)" placeholder="manual / nama provider" />
            <flux:input wire:model="externalCustomerId" label="External customer ID" />
            <flux:input wire:model="externalSubscriptionId" label="External subscription ID" />
            <div class="sm:col-span-2">
                <flux:textarea wire:model="billingNotes" label="Catatan billing" rows="3" />
            </div>
            <div class="sm:col-span-2">
                <flux:button variant="primary" type="submit">Simpan referensi</flux:button>
            </div>
        </form>
    </section>

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <h2 class="text-base font-semibold">Timeline langganan</h2>

        @if ($this->events->isEmpty())
            <p class="mt-4 text-sm text-neutral-500 dark:text-neutral-400">Belum ada event.</p>
        @else
            <ol class="mt-4 space-y-4">
                @foreach ($this->events as $event)
                    <li class="flex gap-3">
                        <span class="mt-1 size-2 shrink-0 rounded-full bg-neutral-400 dark:bg-neutral-500"></span>
                        <div>
                            <p class="text-sm font-medium">{{ $event->event_type->label() }}</p>
                            <p class="text-xs text-neutral-500 dark:text-neutral-400">
                                {{ $event->occurred_at->format('d M Y H:i') }} · {{ $event->source->label() }}
                                @if ($event->actor)
                                    · oleh {{ $event->actor->name }}
                                @endif
                                @if ($event->from_status || $event->to_status)
                                    · {{ $event->from_status?->label() ?? 'Baru' }} → {{ $event->to_status?->label() ?? '—' }}
                                @endif
                            </p>
                            @if (! empty($event->metadata['reason']))
                                <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">{{ $event->metadata['reason'] }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>
</div>
