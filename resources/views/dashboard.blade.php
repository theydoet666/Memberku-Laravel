<x-layouts.app>
    <div class="flex h-full w-full flex-1 flex-col gap-6">
        <div>
            <flux:heading size="xl">Akun saya</flux:heading>
            <flux:subheading>Identitas global MEMBERKU untuk semua usaha yang Anda ikuti.</flux:subheading>
        </div>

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
                    <div class="flex justify-between gap-4">
                        <dt class="text-neutral-500 dark:text-neutral-400">Profil customer</dt>
                        <dd class="text-right font-medium">
                            {{ $user->customerProfile ? 'Tersedia' : 'Belum dibuat' }}
                        </dd>
                    </div>
                </dl>

                <div class="mt-6">
                    <flux:button variant="primary" :href="route('settings.profile')" wire:navigate>
                        Ubah profil
                    </flux:button>
                </div>
            </section>

            <section class="rounded-xl border border-dashed border-neutral-300 bg-neutral-50 p-6 dark:border-neutral-700 dark:bg-neutral-900/50">
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                    Usaha &amp; membership
                </p>

                @php
                    $pendingBusinesses = $user->businesses()
                        ->wherePivot('status', \App\Domain\Tenant\Enums\BusinessUserStatus::Active->value)
                        ->where('businesses.status', \App\Domain\Tenant\Enums\BusinessStatus::Pending->value)
                        ->orderBy('name')
                        ->get();
                @endphp

                @if ($user->activeBusinesses()->exists() || $pendingBusinesses->isNotEmpty())
                    <h2 class="mt-2 text-base font-semibold">Usaha Anda</h2>
                @else
                    <h2 class="mt-2 text-base font-semibold">Belum ada usaha atau membership</h2>
                @endif

                <p class="mt-2 text-sm leading-relaxed text-neutral-600 dark:text-neutral-400">
                    Membership per usaha, kartu digital, dan riwayat stamp akan tampil di sini.
                    Setiap usaha memiliki saldo dan riwayat yang terpisah.
                </p>

                @if ($user->activeBusinesses()->exists())
                    <div class="mt-5 space-y-2">
                        @foreach ($user->activeBusinesses()->orderBy('name')->get() as $business)
                            <a
                                href="{{ route('business.dashboard', $business) }}"
                                class="flex items-center justify-between rounded-lg border border-neutral-200 bg-white px-4 py-3 text-sm font-medium hover:border-neutral-400 dark:border-neutral-700 dark:bg-neutral-900 dark:hover:border-neutral-500"
                            >
                                <span>{{ $business->name }}</span>
                                <span class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">
                                    {{ $business->pivot->role }}
                                </span>
                            </a>
                        @endforeach
                    </div>
                @endif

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

                @unless ($user->isSuperAdmin())
                    <div class="mt-6">
                        <flux:button :href="route('businesses.create')" wire:navigate icon="plus">
                            Daftarkan usaha
                        </flux:button>
                    </div>
                @endunless
            </section>
        </div>
    </div>
</x-layouts.app>
