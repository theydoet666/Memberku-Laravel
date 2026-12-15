<?php

use App\Domain\Platform\Enums\SubscriptionStatus;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Models\Business;
use App\Models\SubscriptionPlan;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public string $search = '';
    public string $statusFilter = '';
    public string $planFilter = '';

    public function mount(): void
    {
        $this->ensureSuperAdmin();
    }

    #[Computed]
    public function businesses()
    {
        return Business::query()
            ->with([
                'subscription.plan',
                'businessUsers' => fn ($query) => $query
                    ->where('role', BusinessRole::Owner->value)
                    ->with('user'),
            ])
            ->when($this->search !== '', function ($query): void {
                $term = '%'.$this->search.'%';

                $query->where(function ($query) use ($term): void {
                    $query->where('name', 'like', $term)
                        ->orWhere('slug', 'like', $term)
                        ->orWhere('email', 'like', $term);
                });
            })
            ->when($this->statusFilter !== '', fn ($query) => $query->whereHas(
                'subscription',
                fn ($query) => $query->where('status', $this->statusFilter),
            ))
            ->when($this->planFilter !== '', fn ($query) => $query->whereHas(
                'subscription',
                fn ($query) => $query->where('subscription_plan_id', $this->planFilter),
            ))
            ->latest('id')
            ->limit(200)
            ->get();
    }

    #[Computed]
    public function plans()
    {
        return SubscriptionPlan::query()->orderBy('sort_order')->orderBy('name')->get();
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
            <flux:heading size="xl" class="mt-1">Langganan tenant</flux:heading>
            <flux:subheading>Kelola paket dan status billing setiap usaha secara manual.</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('platform.plans')" wire:navigate>Paket</flux:button>
            <flux:button :href="route('platform.dashboard')" wire:navigate icon="arrow-left">Dashboard</flux:button>
        </div>
    </div>

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-[240px] flex-1">
                <flux:input wire:model.live.debounce.300ms="search" label="Cari usaha" type="search" placeholder="Nama, slug, atau email" />
            </div>

            <div class="w-full sm:w-48">
                <flux:select wire:model.live="statusFilter" label="Status langganan">
                    <flux:select.option value="">Semua status</flux:select.option>
                    @foreach (SubscriptionStatus::cases() as $status)
                        <flux:select.option value="{{ $status->value }}">{{ $status->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="w-full sm:w-48">
                <flux:select wire:model.live="planFilter" label="Paket">
                    <flux:select.option value="">Semua paket</flux:select.option>
                    @foreach ($this->plans as $plan)
                        <flux:select.option value="{{ $plan->id }}">{{ $plan->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        <div class="mt-5 overflow-x-auto">
            <table class="w-full min-w-[860px] text-left text-sm">
                <thead class="border-b border-neutral-200 text-xs uppercase tracking-wide text-neutral-500 dark:border-neutral-700 dark:text-neutral-400">
                    <tr>
                        <th class="pb-3 pr-4 font-medium">Usaha</th>
                        <th class="pb-3 pr-4 font-medium">Paket</th>
                        <th class="pb-3 pr-4 font-medium">Status</th>
                        <th class="pb-3 pr-4 font-medium">Periode</th>
                        <th class="pb-3 font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                    @forelse ($this->businesses as $business)
                        @php($subscription = $business->subscription)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-medium">{{ $business->name }}</p>
                                <p class="text-xs text-neutral-500 dark:text-neutral-400">
                                    {{ $business->slug }} · {{ $business->businessUsers->first()?->user?->name ?? 'Tanpa owner' }}
                                </p>
                            </td>
                            <td class="py-3 pr-4 text-neutral-600 dark:text-neutral-300">
                                {{ $subscription?->plan?->name ?? '—' }}
                            </td>
                            <td class="py-3 pr-4">
                                @if ($subscription)
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold
                                        {{ $subscription->status === SubscriptionStatus::Active ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' : '' }}
                                        {{ in_array($subscription->status, [SubscriptionStatus::Trial, SubscriptionStatus::PastDue], true) ? 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300' : '' }}
                                        {{ in_array($subscription->status, [SubscriptionStatus::Suspended, SubscriptionStatus::Cancelled, SubscriptionStatus::Expired], true) ? 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300' : '' }}
                                    ">
                                        {{ $subscription->status->label() }}
                                    </span>
                                @else
                                    <span class="text-xs text-neutral-500">Belum ada</span>
                                @endif
                            </td>
                            <td class="py-3 pr-4 text-xs text-neutral-600 dark:text-neutral-300">
                                @if ($subscription)
                                    {{ $subscription->current_period_start?->format('d M Y') ?? '—' }} –
                                    {{ $subscription->current_period_end?->format('d M Y') ?? '—' }}
                                    @if ($subscription->cancel_at_period_end)
                                        <br><span class="text-amber-600 dark:text-amber-300">Dibatalkan pada akhir periode</span>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td class="py-3">
                                @if ($subscription)
                                    <flux:button size="sm" :href="route('platform.subscriptions.show', $subscription)" wire:navigate>
                                        Kelola
                                    </flux:button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-8 text-center text-sm text-neutral-500 dark:text-neutral-400">
                                Tidak ada tenant yang cocok dengan filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
