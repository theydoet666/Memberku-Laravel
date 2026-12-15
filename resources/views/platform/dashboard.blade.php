<x-layouts.app>
    <div class="flex h-full w-full flex-1 flex-col gap-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                    Platform administration
                </p>
                <flux:heading size="xl" class="mt-1">Super Admin</flux:heading>
                <flux:subheading>Ringkasan platform. Akses ke halaman ini dicatat pada activity log.</flux:subheading>
            </div>

            <div class="flex flex-wrap gap-2">
                <flux:button :href="route('platform.subscriptions')" wire:navigate icon="credit-card">
                    Langganan
                </flux:button>
                <flux:button :href="route('platform.plans')" wire:navigate icon="rectangle-stack">
                    Paket
                </flux:button>
                <flux:button :href="route('platform.usage')" wire:navigate icon="chart-bar">
                    Pemakaian
                </flux:button>
                <flux:button :href="route('platform.operations')" wire:navigate icon="server-stack">
                    Operasional
                </flux:button>
                <flux:button :href="route('platform.businesses')" wire:navigate icon="building-storefront">
                    Kelola usaha
                </flux:button>
                <flux:button :href="route('platform.categories')" wire:navigate icon="tag">
                    Kategori
                </flux:button>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
                <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Total akun</p>
                <p class="mt-2 text-2xl font-semibold">{{ number_format($stats['users']) }}</p>
            </section>
            <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
                <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Total usaha</p>
                <p class="mt-2 text-2xl font-semibold">{{ number_format($stats['businesses']) }}</p>
            </section>
            <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
                <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Usaha aktif</p>
                <p class="mt-2 text-2xl font-semibold">{{ number_format($stats['active']) }}</p>
            </section>
            <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
                <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Kategori</p>
                <p class="mt-2 text-2xl font-semibold">{{ number_format($stats['categories']) }}</p>
            </section>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <section class="rounded-xl border border-amber-200 bg-amber-50 p-5 dark:border-amber-500/30 dark:bg-amber-500/10">
                <p class="text-xs uppercase tracking-wide text-amber-700 dark:text-amber-300">Menunggu aktivasi</p>
                <p class="mt-2 text-2xl font-semibold text-amber-900 dark:text-amber-200">{{ number_format($stats['pending']) }}</p>
            </section>
            <section class="rounded-xl border border-red-200 bg-red-50 p-5 dark:border-red-500/30 dark:bg-red-500/10">
                <p class="text-xs uppercase tracking-wide text-red-700 dark:text-red-300">Ditangguhkan</p>
                <p class="mt-2 text-2xl font-semibold text-red-900 dark:text-red-200">{{ number_format($stats['suspended']) }}</p>
            </section>
            <section class="rounded-xl border border-neutral-200 bg-neutral-100 p-5 dark:border-neutral-700 dark:bg-neutral-800">
                <p class="text-xs uppercase tracking-wide text-neutral-600 dark:text-neutral-300">Diarsipkan</p>
                <p class="mt-2 text-2xl font-semibold text-neutral-800 dark:text-neutral-100">{{ number_format($stats['archived']) }}</p>
            </section>
        </div>

        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-base font-semibold">Status langganan</h2>
                <flux:link :href="route('platform.subscriptions')" wire:navigate>Kelola langganan</flux:link>
            </div>
            <div class="mt-4 grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                @foreach ($subscriptionSummary as $status => $count)
                    <div class="rounded-lg border border-neutral-200 p-3 dark:border-neutral-700">
                        <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">
                            {{ \App\Domain\Platform\Enums\SubscriptionStatus::from($status)->label() }}
                        </p>
                        <p class="mt-1 text-xl font-semibold">{{ number_format($count) }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-base font-semibold">Usaha terbaru</h2>
                <flux:link :href="route('platform.businesses')" wire:navigate>Lihat semua</flux:link>
            </div>

            @if ($recentBusinesses->isEmpty())
                <p class="mt-4 text-sm text-neutral-500 dark:text-neutral-400">Belum ada usaha terdaftar.</p>
            @else
                <div class="mt-4 divide-y divide-neutral-200 dark:divide-neutral-700">
                    @foreach ($recentBusinesses as $business)
                        <div class="flex flex-wrap items-center justify-between gap-3 py-3">
                            <div>
                                <p class="text-sm font-medium">{{ $business->name }}</p>
                                <p class="text-xs text-neutral-500 dark:text-neutral-400">
                                    {{ $business->category?->name ?? 'Tanpa kategori' }} ·
                                    {{ $business->businessUsers->first()?->user?->name ?? 'Tanpa owner' }}
                                    @if ($business->subscription)
                                        · {{ $business->subscription->plan?->name ?? 'Tanpa paket' }}
                                    @endif
                                </p>
                            </div>
                            <span class="rounded-full border border-neutral-300 px-2.5 py-1 text-xs font-semibold text-neutral-700 dark:border-neutral-600 dark:text-neutral-300">
                                {{ $business->status->label() }}
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="rounded-xl border border-neutral-200 bg-white p-6 text-sm leading-relaxed text-neutral-600 dark:border-neutral-700 dark:bg-neutral-900 dark:text-neutral-400">
            Super admin tidak otomatis memiliki akses operasional ke tenant. Untuk membuka data usaha,
            akun tetap harus terdaftar pada <code class="rounded bg-neutral-100 px-1 py-0.5 text-xs dark:bg-neutral-800">business_users</code>
            dengan status aktif. Setiap akses ke halaman platform dicatat pada activity log.
        </section>
    </div>
</x-layouts.app>
