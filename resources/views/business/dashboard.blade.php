<x-layouts.app>
    <div class="flex h-full w-full flex-1 flex-col gap-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                    Business context
                </p>
                <flux:heading size="xl" class="mt-1">{{ $context->business->name }}</flux:heading>
                <flux:subheading>
                    {{ $context->business->category?->name ?? 'Tanpa kategori' }} · {{ $context->business->timezone }} ·
                    {{ $context->business->currency }}
                </flux:subheading>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-sm">
                @if ($context->can(\App\Domain\Tenant\Enums\Permission::ReportView))
                    <flux:button size="sm" :href="route('business.reports.index', $context->business)" wire:navigate icon="chart-bar">
                        Laporan
                    </flux:button>
                @endif

                @if ($context->can(\App\Domain\Tenant\Enums\Permission::StaffView))
                    <flux:button size="sm" :href="route('business.team', $context->business)" wire:navigate icon="users">
                        Tim
                    </flux:button>
                @endif

                @if ($context->can(\App\Domain\Tenant\Enums\Permission::BusinessUpdate))
                    <flux:button size="sm" :href="route('business.settings', $context->business)" wire:navigate icon="cog-6-tooth">
                        Pengaturan
                    </flux:button>
                @endif

                <span class="rounded-full bg-neutral-900 px-3 py-1 font-medium text-white dark:bg-white dark:text-neutral-900">
                    {{ $context->membership->role->label() }}
                </span>
                <span class="rounded-full border border-neutral-300 px-3 py-1 font-medium text-neutral-700 dark:border-neutral-600 dark:text-neutral-300">
                    {{ $context->business->status->label() }}
                </span>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
                <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Role Anda</p>
                <p class="mt-2 text-lg font-semibold">{{ $context->membership->role->label() }}</p>
                <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">
                    Role berlaku hanya untuk usaha ini.
                </p>
            </section>

            <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
                <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Permission</p>
                <p class="mt-2 text-lg font-semibold">{{ count($context->membership->role->permissions()) }}</p>
                <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">
                    Dihitung dari matrix role tenant.
                </p>
            </section>

            <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
                <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Staff</p>
                <p class="mt-2 text-lg font-semibold">{{ $members->count() }}</p>
                <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">
                    Termasuk owner dan undangan.
                </p>
            </section>
        </div>

        @if ($summary !== null)
            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold">Ringkasan 30 hari terakhir</h2>
                        <p class="text-xs text-neutral-500 dark:text-neutral-400">Dihitung dari ledger dan transaksi tervalidasi.</p>
                    </div>
                    <flux:button size="sm" :href="route('business.reports.index', $context->business)" wire:navigate>
                        Buka laporan lengkap
                    </flux:button>
                </div>

                <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="rounded-lg border border-neutral-200 p-4 dark:border-neutral-700">
                        <p class="text-xs text-neutral-500 dark:text-neutral-400">Member aktif / baru</p>
                        <p class="mt-1 text-xl font-semibold">{{ $summary['active_members'] }} <span class="text-sm font-normal text-neutral-500">(+{{ $summary['new_members'] }})</span></p>
                    </div>
                    <div class="rounded-lg border border-neutral-200 p-4 dark:border-neutral-700">
                        <p class="text-xs text-neutral-500 dark:text-neutral-400">Transaksi selesai</p>
                        <p class="mt-1 text-xl font-semibold">{{ $summary['transactions_completed'] }}</p>
                        <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">{{ $context->business->currency }} {{ number_format((float) $summary['transactions_revenue'], 0, ',', '.') }}</p>
                    </div>
                    <div class="rounded-lg border border-neutral-200 p-4 dark:border-neutral-700">
                        <p class="text-xs text-neutral-500 dark:text-neutral-400">Stamp earned / redeemed</p>
                        <p class="mt-1 text-xl font-semibold">+{{ $summary['stamps_earned'] }} / -{{ $summary['stamps_redeemed'] }}</p>
                        <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">Expired {{ $summary['stamps_expired'] }} · Adj {{ $summary['stamps_adjusted'] }}</p>
                    </div>
                    <div class="rounded-lg border border-neutral-200 p-4 dark:border-neutral-700">
                        <p class="text-xs text-neutral-500 dark:text-neutral-400">Penukaran reward</p>
                        <p class="mt-1 text-xl font-semibold">{{ $summary['redemptions_confirmed'] + $summary['redemptions_fulfilled'] }}</p>
                        <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">Fulfilled {{ $summary['redemptions_fulfilled'] }} · Batal {{ $summary['redemptions_cancelled'] }}</p>
                    </div>
                </div>
            </section>
        @endif

        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-base font-semibold">Permission aktif</h2>
                <span class="text-xs text-neutral-500 dark:text-neutral-400">Matrix role tenant</span>
            </div>

            <ul class="mt-4 flex flex-wrap gap-2">
                @foreach ($context->membership->role->permissions() as $permission)
                    <li class="rounded-full border border-neutral-200 bg-neutral-50 px-3 py-1 text-xs font-medium text-neutral-700 dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-300">
                        {{ $permission->label() }}
                    </li>
                @endforeach
            </ul>
        </section>

        @if ($members->isNotEmpty())
            @if ($summary !== null)
            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold">Ringkasan 30 hari terakhir</h2>
                        <p class="text-xs text-neutral-500 dark:text-neutral-400">Dihitung dari ledger dan transaksi tervalidasi.</p>
                    </div>
                    <flux:button size="sm" :href="route('business.reports.index', $context->business)" wire:navigate>
                        Buka laporan lengkap
                    </flux:button>
                </div>

                <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="rounded-lg border border-neutral-200 p-4 dark:border-neutral-700">
                        <p class="text-xs text-neutral-500 dark:text-neutral-400">Member aktif / baru</p>
                        <p class="mt-1 text-xl font-semibold">{{ $summary['active_members'] }} <span class="text-sm font-normal text-neutral-500">(+{{ $summary['new_members'] }})</span></p>
                    </div>
                    <div class="rounded-lg border border-neutral-200 p-4 dark:border-neutral-700">
                        <p class="text-xs text-neutral-500 dark:text-neutral-400">Transaksi selesai</p>
                        <p class="mt-1 text-xl font-semibold">{{ $summary['transactions_completed'] }}</p>
                        <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">{{ $context->business->currency }} {{ number_format((float) $summary['transactions_revenue'], 0, ',', '.') }}</p>
                    </div>
                    <div class="rounded-lg border border-neutral-200 p-4 dark:border-neutral-700">
                        <p class="text-xs text-neutral-500 dark:text-neutral-400">Stamp earned / redeemed</p>
                        <p class="mt-1 text-xl font-semibold">+{{ $summary['stamps_earned'] }} / -{{ $summary['stamps_redeemed'] }}</p>
                        <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">Expired {{ $summary['stamps_expired'] }} · Adj {{ $summary['stamps_adjusted'] }}</p>
                    </div>
                    <div class="rounded-lg border border-neutral-200 p-4 dark:border-neutral-700">
                        <p class="text-xs text-neutral-500 dark:text-neutral-400">Penukaran reward</p>
                        <p class="mt-1 text-xl font-semibold">{{ $summary['redemptions_confirmed'] + $summary['redemptions_fulfilled'] }}</p>
                        <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">Fulfilled {{ $summary['redemptions_fulfilled'] }} · Batal {{ $summary['redemptions_cancelled'] }}</p>
                    </div>
                </div>
            </section>
        @endif

        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-base font-semibold">Tim usaha</h2>
                    <span class="text-xs text-neutral-500 dark:text-neutral-400">Hanya data usaha ini</span>
                </div>

                <div class="mt-4 divide-y divide-neutral-200 dark:divide-neutral-700">
                    @foreach ($members as $member)
                        <div class="flex flex-wrap items-center justify-between gap-3 py-3">
                            <div>
                                <p class="text-sm font-medium">{{ $member->user->name }}</p>
                                <p class="text-xs text-neutral-500 dark:text-neutral-400">
                                    {{ $member->user->email }} · {{ $member->status->label() }}
                                </p>
                            </div>

                            <div class="flex items-center gap-3">
                                <span class="text-xs font-semibold uppercase tracking-wide text-neutral-500 dark:text-neutral-400">
                                    {{ $member->role->label() }}
                                </span>

                                @can('view', $member)
                                    <flux:button size="sm" :href="route('business.team.show', [$context->business, $member])" wire:navigate>
                                        Detail
                                    </flux:button>
                                @endcan
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <p class="text-xs leading-relaxed text-neutral-500 dark:text-neutral-400">
            Modul transaksi, stamp, reward, dan laporan akan ditambahkan pada phase berikutnya.
            Konteks usaha ini sudah divalidasi dari keanggotaan aktif, bukan dari input browser.
        </p>
    </div>
</x-layouts.app>
