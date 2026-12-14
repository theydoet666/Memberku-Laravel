<x-layouts.app>
    <div class="flex h-full w-full flex-1 flex-col gap-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <flux:heading size="xl">Akun saya</flux:heading>
                <flux:subheading>Identitas global MEMBERKU untuk semua usaha yang Anda ikuti.</flux:subheading>
            </div>

            <flux:button :href="route('settings.profile')" wire:navigate icon="cog-6-tooth">
                Ubah profil
            </flux:button>
        </div>

        @if (session('status'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
                {{ session('status') }}
            </div>
        @endif

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Profil</h2>

                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-neutral-500 dark:text-neutral-400">Nama</dt>
                        <dd class="text-right font-medium">{{ $user->name }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-neutral-500 dark:text-neutral-400">Email</dt>
                        <dd class="text-right font-medium">{{ $user->email }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-neutral-500 dark:text-neutral-400">Telepon</dt>
                        <dd class="text-right font-medium">{{ $user->phone ?: 'Belum diisi' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-neutral-500 dark:text-neutral-400">Status akun</dt>
                        <dd class="text-right font-medium">{{ $user->status->label() }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-neutral-500 dark:text-neutral-400">Verifikasi email</dt>
                        <dd class="text-right font-medium">
                            {{ $user->hasVerifiedEmail() ? 'Terverifikasi' : 'Belum terverifikasi' }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Membership saya</h2>

                @if ($memberships->isEmpty())
                    <p class="mt-3 text-sm leading-relaxed text-neutral-500 dark:text-neutral-400">
                        Anda belum menjadi member di usaha mana pun.
                        Buka tautan atau QR join yang dibagikan usaha untuk bergabung.
                    </p>
                @else
                    <div class="mt-4 space-y-2">
                        @foreach ($memberships as $membership)
                            <a
                                href="{{ route('membership.card', $membership) }}"
                                class="flex items-center justify-between rounded-lg border border-neutral-200 bg-neutral-50 px-4 py-3 text-sm hover:border-neutral-400 dark:border-neutral-700 dark:bg-neutral-800/60 dark:hover:border-neutral-500"
                            >
                                <div class="min-w-0">
                                    <p class="truncate font-medium">{{ $membership->business->name }}</p>
                                    <p class="text-xs text-neutral-500 dark:text-neutral-400">
                                        {{ $membership->member_number }} · bergabung {{ $membership->joined_at->format('d M Y') }}
                                    </p>
                                    @if ($membership->loyaltyWallets->isNotEmpty())
                                        <p class="mt-1 text-xs font-medium text-neutral-600 dark:text-neutral-300">
                                            @foreach ($membership->loyaltyWallets as $wallet)
                                                {{ $wallet->program?->name ?? 'Program' }}: {{ $wallet->balance_stamps }} stamp{{ ! $loop->last ? ' · ' : '' }}
                                            @endforeach
                                        </p>
                                    @endif
                                </div>
                                <span class="ml-3 shrink-0 text-xs font-semibold uppercase tracking-wide {{ $membership->status->isActive() ? 'text-emerald-600 dark:text-emerald-400' : 'text-neutral-500 dark:text-neutral-400' }}">
                                    {{ $membership->status->label() }}
                                </span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <h2 class="text-base font-semibold">Usaha Anda</h2>
            <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                Usaha tempat Anda menjadi staff atau owner. Pilih untuk membuka dashboard usaha.
            </p>

            @php
                $pendingBusinesses = $user->businesses()
                    ->wherePivot('status', \App\Domain\Tenant\Enums\BusinessUserStatus::Active->value)
                    ->where('businesses.status', \App\Domain\Tenant\Enums\BusinessStatus::Pending->value)
                    ->orderBy('name')
                    ->get();
            @endphp

            @if ($businesses->isEmpty() && $pendingBusinesses->isEmpty())
                <p class="mt-3 text-sm text-neutral-500 dark:text-neutral-400">
                    Belum ada usaha yang Anda kelola.
                </p>
            @else
                <div class="mt-4 space-y-2">
                    @foreach ($businesses as $business)
                        <a
                            href="{{ route('business.dashboard', $business) }}"
                            class="flex items-center justify-between rounded-lg border border-neutral-200 bg-neutral-50 px-4 py-3 text-sm font-medium hover:border-neutral-400 dark:border-neutral-700 dark:bg-neutral-800/60 dark:hover:border-neutral-500"
                        >
                            <span>{{ $business->name }}</span>
                            <span class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">
                                {{ $business->pivot->role }}
                            </span>
                        </a>
                    @endforeach
                </div>

                @if ($pendingBusinesses->isNotEmpty())
                    <div class="mt-4 space-y-2">
                        @foreach ($pendingBusinesses as $business)
                            <a
                                href="{{ route('business.onboarding', $business) }}"
                                class="flex items-center justify-between rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 hover:border-amber-400 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200"
                            >
                                <span>{{ $business->name }}</span>
                                <span class="text-xs uppercase tracking-wide">Menunggu aktivasi</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            @endif

            @unless ($user->isSuperAdmin())
                <div class="mt-6">
                    <flux:button :href="route('businesses.create')" wire:navigate icon="plus">
                        Daftarkan usaha
                    </flux:button>
                </div>
            @endunless
        </section>
    </div>
</x-layouts.app>
