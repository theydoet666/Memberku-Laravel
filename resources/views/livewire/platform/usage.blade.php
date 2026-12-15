<?php

use App\Domain\Platform\Enums\SubscriptionStatus;
use App\Domain\Platform\Enums\UsageMetric;
use App\Domain\Platform\SubscriptionUsageService;
use App\Models\Business;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public string $search = '';
    public string $riskFilter = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);
    }

    #[Computed]
    public function businesses()
    {
        $usage = app(SubscriptionUsageService::class);

        return Business::query()
            ->with('subscription.plan')
            ->when($this->search !== '', function ($query): void {
                $term = '%'.$this->search.'%';

                $query->where(function ($query) use ($term): void {
                    $query->where('name', 'like', $term)
                        ->orWhere('slug', 'like', $term);
                });
            })
            ->orderBy('name')
            ->limit(150)
            ->get()
            ->map(fn (Business $business): array => [
                'business' => $business,
                'usage' => $usage->snapshot($business),
            ])
            ->filter(function (array $row): bool {
                $snapshot = $row['usage'];

                return match ($this->riskFilter) {
                    'at_limit' => collect(UsageMetric::cases())->contains(
                        fn (UsageMetric $metric): bool => $snapshot->isAtLimit($metric),
                    ),
                    'near_limit' => collect(UsageMetric::cases())->contains(
                        fn (UsageMetric $metric): bool => $snapshot->isNearLimit($metric) || $snapshot->isAtLimit($metric),
                    ),
                    'blocked' => ! $snapshot->subscription->allowsAccess(),
                    default => true,
                };
            })
            ->values();
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                Platform
            </p>
            <flux:heading size="xl" class="mt-1">Pemakaian kuota tenant</flux:heading>
            <flux:subheading>Pantau tenant yang mendekati batas paket dan yang aksesnya dibatasi.</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('platform.subscriptions')" wire:navigate>Langganan</flux:button>
            <flux:button :href="route('platform.dashboard')" wire:navigate icon="arrow-left">Dashboard</flux:button>
        </div>
    </div>

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-[240px] flex-1">
                <flux:input wire:model.live.debounce.300ms="search" label="Cari usaha" type="search" placeholder="Nama atau slug" />
            </div>

            <div class="w-full sm:w-56">
                <flux:select wire:model.live="riskFilter" label="Risiko kuota">
                    <flux:select.option value="">Semua tenant</flux:select.option>
                    <flux:select.option value="near_limit">Mendekati / mencapai batas</flux:select.option>
                    <flux:select.option value="at_limit">Kuota tercapai</flux:select.option>
                    <flux:select.option value="blocked">Akses dibatasi</flux:select.option>
                </flux:select>
            </div>
        </div>

        <div class="mt-5 overflow-x-auto">
            <table class="w-full min-w-[960px] text-left text-sm">
                <thead class="border-b border-neutral-200 text-xs uppercase tracking-wide text-neutral-500 dark:border-neutral-700 dark:text-neutral-400">
                    <tr>
                        <th class="pb-3 pr-4 font-medium">Usaha</th>
                        <th class="pb-3 pr-4 font-medium">Paket / status</th>
                        @foreach (UsageMetric::cases() as $metric)
                            <th class="pb-3 pr-4 font-medium">{{ $metric->label() }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                    @forelse ($this->businesses as $row)
                        @php($snapshot = $row['usage'])
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-medium">{{ $row['business']->name }}</p>
                                <p class="text-xs text-neutral-500 dark:text-neutral-400">{{ $row['business']->slug }}</p>
                            </td>
                            <td class="py-3 pr-4">
                                <p class="text-sm">{{ $snapshot->plan->name }}</p>
                                <p class="text-xs font-medium
                                    {{ $snapshot->subscription->status === SubscriptionStatus::Active ? 'text-emerald-600 dark:text-emerald-300' : '' }}
                                    {{ in_array($snapshot->subscription->status, [SubscriptionStatus::Trial, SubscriptionStatus::PastDue], true) ? 'text-amber-600 dark:text-amber-300' : '' }}
                                    {{ ! $snapshot->subscription->allowsAccess() ? 'text-red-600 dark:text-red-300' : '' }}
                                ">
                                    {{ $snapshot->subscription->status->label() }}
                                </p>
                            </td>
                            @foreach (UsageMetric::cases() as $metric)
                                <td class="py-3 pr-4">
                                    <p class="text-sm text-neutral-700 dark:text-neutral-200">
                                        {{ number_format($snapshot->used($metric)) }}
                                        @if ($snapshot->limit($metric) !== null)
                                            / {{ number_format((int) $snapshot->limit($metric)) }}
                                        @else
                                            · ∞
                                        @endif
                                    </p>
                                    @if ($snapshot->percent($metric) !== null)
                                        <div class="mt-1.5 h-1.5 w-24 overflow-hidden rounded-full bg-neutral-200 dark:bg-neutral-700">
                                            <div class="h-full rounded-full {{ $snapshot->isAtLimit($metric) ? 'bg-red-500' : ($snapshot->isNearLimit($metric) ? 'bg-amber-500' : 'bg-emerald-500') }}"
                                                style="width: {{ min(100, $snapshot->percent($metric)) }}%"></div>
                                        </div>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ 2 + count(UsageMetric::cases()) }}" class="py-8 text-center text-sm text-neutral-500 dark:text-neutral-400">
                                Tidak ada tenant yang cocok dengan filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
