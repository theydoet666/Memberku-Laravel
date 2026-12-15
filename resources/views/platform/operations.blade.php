<x-layouts.app>
    <div class="flex h-full w-full flex-1 flex-col gap-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                    Platform
                </p>
                <flux:heading size="xl" class="mt-1">Operasional platform</flux:heading>
                <flux:subheading>Status scheduler, queue, dan ringkasan langganan tenant.</flux:subheading>
            </div>

            <div class="flex flex-wrap gap-2">
                <flux:button :href="route('platform.subscriptions')" wire:navigate>Langganan</flux:button>
                <flux:button :href="route('platform.usage')" wire:navigate>Pemakaian</flux:button>
                <flux:button :href="route('platform.dashboard')" wire:navigate icon="arrow-left">Dashboard</flux:button>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @php
                $heartbeats = [
                    ['label' => 'Scheduler', 'data' => $overview['scheduler']],
                    ['label' => 'Queue worker', 'data' => $overview['queue_worker']],
                ];
            @endphp

            @foreach ($heartbeats as $item)
                @php($heartbeat = $item['data'])
                <section class="rounded-xl border p-5
                    {{ $heartbeat['status'] === 'healthy' ? 'border-emerald-200 bg-emerald-50 dark:border-emerald-500/30 dark:bg-emerald-500/10' : '' }}
                    {{ $heartbeat['status'] === 'stale' ? 'border-amber-200 bg-amber-50 dark:border-amber-500/30 dark:bg-amber-500/10' : '' }}
                    {{ $heartbeat['status'] === 'missing' ? 'border-red-200 bg-red-50 dark:border-red-500/30 dark:bg-red-500/10' : '' }}
                ">
                    <p class="text-xs uppercase tracking-wide text-neutral-600 dark:text-neutral-300">{{ $item['label'] }}</p>
                    <p class="mt-2 text-lg font-semibold">{{ $heartbeat['label'] }}</p>
                    <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">
                        @if ($heartbeat['last_seen_at'])
                            Terakhir {{ $heartbeat['last_seen_at']->diffForHumans() }} ({{ $heartbeat['age_minutes'] }} menit)
                        @else
                            Belum ada heartbeat tercatat.
                        @endif
                    </p>
                </section>
            @endforeach

            <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
                <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Queue menunggu</p>
                <p class="mt-2 text-2xl font-semibold">{{ number_format($overview['queue']['pending']) }}</p>
                <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">{{ number_format($overview['queue']['reserved']) }} sedang diproses</p>
            </section>

            <section class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
                <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Job gagal</p>
                <p class="mt-2 text-2xl font-semibold">{{ number_format($overview['queue']['failed']) }}</p>
                <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">
                    @if ($overview['queue']['oldest_created_at'])
                        Antrean tertua {{ $overview['queue']['oldest_created_at']->diffForHumans() }}
                    @else
                        Tidak ada antrean tertunda.
                    @endif
                </p>
            </section>
        </div>

        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <h2 class="text-base font-semibold">Ringkasan status langganan</h2>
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
            <h2 class="text-base font-semibold">Job gagal terakhir</h2>
            @if (empty($overview['failed_jobs']))
                <p class="mt-4 text-sm text-neutral-500 dark:text-neutral-400">Tidak ada job gagal.</p>
            @else
                <div class="mt-4 divide-y divide-neutral-200 dark:divide-neutral-700">
                    @foreach ($overview['failed_jobs'] as $job)
                        <div class="py-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-medium">{{ $job['job'] }}</p>
                                <p class="text-xs text-neutral-500 dark:text-neutral-400">
                                    {{ $job['failed_at']?->format('d M Y H:i') }} · {{ $job['queue'] }}
                                </p>
                            </div>
                            <p class="mt-1 break-words text-xs text-red-600 dark:text-red-300">{{ $job['exception'] }}</p>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Jadwal terjadwal</h2>
                <div class="mt-4 divide-y divide-neutral-200 text-sm dark:divide-neutral-700">
                    @foreach ($overview['scheduled_commands'] as $command)
                        <div class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <div>
                                <p class="font-medium"><code class="rounded bg-neutral-100 px-1 py-0.5 text-xs dark:bg-neutral-800">{{ $command['command'] }}</code></p>
                                <p class="text-xs text-neutral-500 dark:text-neutral-400">{{ $command['purpose'] }}</p>
                            </div>
                            <span class="text-xs text-neutral-500 dark:text-neutral-400">{{ $command['schedule'] }}</span>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Retensi</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-center justify-between">
                        <dt class="text-neutral-600 dark:text-neutral-300">Backup terjadwal</dt>
                        <dd class="font-medium">{{ $overview['retention']['backup_days'] }} hari</dd>
                    </div>
                    <div class="flex items-center justify-between">
                        <dt class="text-neutral-600 dark:text-neutral-300">Retensi data tenant</dt>
                        <dd class="font-medium">{{ $overview['retention']['data_days'] }} hari</dd>
                    </div>
                </dl>
                <p class="mt-4 text-xs leading-relaxed text-neutral-500 dark:text-neutral-400">
                    Prosedur backup, restore, dan retensi dijelaskan pada <code class="rounded bg-neutral-100 px-1 py-0.5 dark:bg-neutral-800">docs/BACKUP_RESTORE.md</code>.
                    Konfigurasi dapat diubah melalui variabel lingkungan <code class="rounded bg-neutral-100 px-1 py-0.5 dark:bg-neutral-800">PLATFORM_BACKUP_RETENTION_DAYS</code>.
                </p>
            </section>
        </div>
    </div>
</x-layouts.app>
