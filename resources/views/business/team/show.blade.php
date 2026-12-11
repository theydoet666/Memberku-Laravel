<x-layouts.app>
    <div class="flex h-full w-full flex-1 flex-col gap-6">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $context->business->name }}
            </p>
            <flux:heading size="xl" class="mt-1">{{ $businessUser->user->name }}</flux:heading>
            <flux:subheading>Detail anggota tim dalam konteks usaha aktif.</flux:subheading>
        </div>

        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <dl class="grid gap-4 sm:grid-cols-2">
                <div>
                    <dt class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Email</dt>
                    <dd class="mt-1 text-sm font-medium">{{ $businessUser->user->email }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Telepon</dt>
                    <dd class="mt-1 text-sm font-medium">{{ $businessUser->user->phone ?: 'Belum diisi' }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Role</dt>
                    <dd class="mt-1 text-sm font-medium">{{ $businessUser->role->label() }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Status</dt>
                    <dd class="mt-1 text-sm font-medium">{{ $businessUser->status->label() }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Bergabung</dt>
                    <dd class="mt-1 text-sm font-medium">
                        {{ $businessUser->joined_at?->format('d M Y H:i') ?? 'Belum bergabung' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Diundang oleh</dt>
                    <dd class="mt-1 text-sm font-medium">{{ $businessUser->inviter?->name ?? '—' }}</dd>
                </div>
            </dl>

            <div class="mt-6">
                <flux:button :href="route('business.dashboard', $context->business)" wire:navigate>
                    Kembali ke dashboard usaha
                </flux:button>
            </div>
        </section>
    </div>
</x-layouts.app>
