<?php

use App\Domain\Platform\Enums\SubscriptionStatus;
use App\Domain\Platform\SubscriptionService;
use App\Domain\Platform\SubscriptionUsage;
use App\Domain\Platform\SubscriptionUsageService;
use App\Domain\Platform\Enums\UsageMetric;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Models\Business;
use App\Models\BusinessSubscription;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Business $business;

    public function mount(Business $business, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless($context->can(Permission::BillingView), 403);

        $this->business = $business;
    }

    #[Computed]
    public function subscription(): BusinessSubscription
    {
        return app(SubscriptionService::class)->forBusiness($this->business);
    }

    #[Computed]
    public function usage(): SubscriptionUsage
    {
        return app(SubscriptionUsageService::class)->snapshot($this->business);
    }

    #[Computed]
    public function events()
    {
        return $this->subscription->events()->with('actor')->limit(15)->get();
    }
}; ?>

<div class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                Langganan
            </p>
            <flux:heading size="xl" class="mt-1">{{ $business->name }}</flux:heading>
            <flux:subheading>Paket, masa berlaku, dan pemakaian kuota usaha ini.</flux:subheading>
        </div>

        <flux:button :href="route('business.dashboard', $business)" wire:navigate icon="arrow-left">
            Dashboard usaha
        </flux:button>
    </div>

    @if ($this->subscription->status === SubscriptionStatus::PastDue)
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
            <p class="font-semibold">Pembayaran belum dikonfirmasi.</p>
            <p class="mt-1">Masa tenggang berakhir {{ $this->subscription->grace_ends_at?->format('d M Y H:i') ?? '—' }}. Hubungi admin platform untuk mengaktifkan kembali langganan.</p>
        </div>
    @endif

    @if (! $this->subscription->allowsAccess())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
            <p class="font-semibold">Akses operasional sedang dibatasi.</p>
            <p class="mt-1">{{ $this->subscription->status->description() }}</p>
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
            <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Paket</p>
            <p class="mt-2 text-lg font-semibold">{{ $this->usage->plan->name }}</p>
            <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">{{ $this->usage->plan->priceLabel() }} / {{ $this->usage->plan->billing_interval->label() }}</p>
        </section>

        <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
            <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Status</p>
            <p class="mt-2 text-lg font-semibold">{{ $this->subscription->status->label() }}</p>
            <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">Diperbarui {{ $this->subscription->updated_at?->format('d M Y H:i') }}</p>
        </section>

        <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
            <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Periode berjalan</p>
            <p class="mt-2 text-lg font-semibold">{{ $this->usage->periodStart->format('d M') }} – {{ $this->usage->periodEnd->format('d M Y') }}</p>
            <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">
                {{ $this->subscription->cancel_at_period_end ? 'Dibatalkan pada akhir periode' : 'Perpanjangan manual oleh platform' }}
            </p>
        </section>

        <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
            <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Masa percobaan</p>
            <p class="mt-2 text-lg font-semibold">{{ $this->subscription->trial_ends_at?->format('d M Y') ?? '—' }}</p>
            <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">{{ $this->subscription->status->description() }}</p>
        </section>
    </div>

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-base font-semibold">Pemakaian kuota</h2>
            <span class="text-xs text-neutral-500 dark:text-neutral-400">Dihitung per periode berjalan</span>
        </div>

        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            @foreach ($this->usage->entries() as $entry)
                <div class="rounded-lg border border-neutral-200 p-4 dark:border-neutral-700">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-medium">{{ $entry['metric']->label() }}</p>
                        <p class="text-sm text-neutral-600 dark:text-neutral-300">
                            {{ number_format($entry['used']) }}
                            @if ($entry['limit'] !== null)
                                / {{ number_format($entry['limit']) }}
                            @else
                                · tanpa batas
                            @endif
                        </p>
                    </div>

                    @if ($entry['percent'] !== null)
                        <div class="mt-3 h-2 overflow-hidden rounded-full bg-neutral-200 dark:bg-neutral-700">
                            <div class="h-full rounded-full {{ $entry['at_limit'] ? 'bg-red-500' : ($entry['percent'] >= 80 ? 'bg-amber-500' : 'bg-emerald-500') }}"
                                style="width: {{ min(100, $entry['percent']) }}%"></div>
                        </div>
                        <p class="mt-2 text-xs text-neutral-500 dark:text-neutral-400">
                            {{ $entry['at_limit'] ? 'Kuota tercapai' : 'Tersisa '.number_format((int) $entry['remaining']) }}
                        </p>
                    @else
                        <p class="mt-3 text-xs text-neutral-500 dark:text-neutral-400">Paket ini tidak membatasi metrik tersebut.</p>
                    @endif
                </div>
            @endforeach
        </div>
    </section>

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <h2 class="text-base font-semibold">Riwayat langganan</h2>

        @if ($this->events->isEmpty())
            <p class="mt-4 text-sm text-neutral-500 dark:text-neutral-400">Belum ada perubahan langganan.</p>
        @else
            <ol class="mt-4 space-y-4">
                @foreach ($this->events as $event)
                    <li class="flex gap-3">
                        <span class="mt-1 size-2 shrink-0 rounded-full bg-neutral-400 dark:bg-neutral-500"></span>
                        <div>
                            <p class="text-sm font-medium">{{ $event->event_type->label() }}</p>
                            <p class="text-xs text-neutral-500 dark:text-neutral-400">
                                {{ $event->occurred_at->format('d M Y H:i') }} · {{ $event->source->label() }}
                                @if ($event->from_status || $event->to_status)
                                    · {{ $event->from_status?->label() ?? 'Baru' }} → {{ $event->to_status?->label() ?? '—' }}
                                @endif
                            </p>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>

    <section class="rounded-xl border border-neutral-200 bg-neutral-50 p-6 text-sm leading-relaxed text-neutral-600 dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-300">
        <p class="font-semibold text-neutral-800 dark:text-neutral-100">Pembayaran online belum diaktifkan.</p>
        <p class="mt-2">
            MEMBERKU belum memilih penyedia pembayaran. Perubahan paket, perpanjangan, dan konfirmasi pembayaran dilakukan
            oleh Super Admin platform secara manual. Hubungi admin platform untuk upgrade paket atau menyelesaikan tagihan.
        </p>
    </section>
</div>
