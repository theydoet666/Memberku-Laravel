<x-layouts.app.sidebar>
    @php
        $bannerBusiness = request()->route('business');
        $bannerSubscription = null;

        if ($bannerBusiness instanceof \App\Models\Business && auth()->check()) {
            $bannerSubscription = $bannerBusiness->subscription;
        }
    @endphp

    <flux:main>
        @if ($bannerSubscription !== null)
            @if (! $bannerSubscription->allowsAccess())
                <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
                    <p class="font-semibold">Langganan {{ $bannerSubscription->status->label() }}.</p>
                    <p class="mt-1">
                        {{ $bannerSubscription->status->description() }}
                        <a href="{{ route('business.billing', $bannerBusiness) }}" wire:navigate class="font-semibold underline">Buka halaman langganan</a>.
                    </p>
                </div>
            @elseif ($bannerSubscription->status === \App\Domain\Platform\Enums\SubscriptionStatus::PastDue)
                <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                    <p class="font-semibold">Langganan menunggu pembayaran.</p>
                    <p class="mt-1">
                        Masa tenggang berakhir {{ $bannerSubscription->grace_ends_at?->format('d M Y H:i') ?? 'segera' }}.
                        <a href="{{ route('business.billing', $bannerBusiness) }}" wire:navigate class="font-semibold underline">Lihat detail</a>.
                    </p>
                </div>
            @elseif ($bannerSubscription->trialEndsSoon())
                <div class="mb-6 rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-900 dark:border-indigo-500/30 dark:bg-indigo-500/10 dark:text-indigo-200">
                    <p class="font-semibold">Masa percobaan berakhir {{ $bannerSubscription->trial_ends_at?->format('d M Y') }}.</p>
                    <p class="mt-1">
                        Hubungi admin platform untuk melanjutkan langganan.
                        <a href="{{ route('business.billing', $bannerBusiness) }}" wire:navigate class="font-semibold underline">Lihat langganan</a>.
                    </p>
                </div>
            @endif
        @endif

        {{ $slot }}
    </flux:main>
</x-layouts.app.sidebar>
