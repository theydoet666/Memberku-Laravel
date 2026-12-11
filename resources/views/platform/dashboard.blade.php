<x-layouts.app>
    <div class="flex h-full w-full flex-1 flex-col gap-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                    Platform administration
                </p>
                <flux:heading size="xl" class="mt-1">Super Admin</flux:heading>
                <flux:subheading>Jalur khusus platform, terpisah dari konteks tenant.</flux:subheading>
            </div>

            <span class="rounded-full bg-neutral-900 px-3 py-1 text-sm font-medium text-white dark:bg-white dark:text-neutral-900">
                super_admin
            </span>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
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
                <p class="mt-2 text-2xl font-semibold">{{ number_format($stats['active_businesses']) }}</p>
            </section>
        </div>

        <section class="rounded-xl border border-neutral-200 bg-white p-6 text-sm leading-relaxed text-neutral-600 dark:border-neutral-700 dark:bg-neutral-900 dark:text-neutral-400">
            Super admin tidak otomatis memiliki akses operasional ke tenant. Untuk membuka data usaha,
            akun tetap harus terdaftar pada <code class="rounded bg-neutral-100 px-1 py-0.5 text-xs dark:bg-neutral-800">business_users</code>
            dengan status aktif. Setiap akses ke halaman platform dicatat pada activity log.
        </section>
    </div>
</x-layouts.app>
