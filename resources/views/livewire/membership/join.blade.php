<?php

use App\Domain\Membership\MembershipService;
use App\Domain\Membership\QrCodeService;
use App\Models\Business;
use App\Models\Membership;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Business $business;
    public ?Membership $membership = null;
    public ?string $joinQr = null;
    public ?string $logoUrl = null;
    public string $brandColor = '#18181b';

    public function mount(Business $business): void
    {
        $this->business = $business;
        $this->membership = Auth::user()->membershipAt($business);
        $this->brandColor = $business->brand_color ?: '#18181b';
        $this->logoUrl = $business->logo_path
            ? Storage::disk('public')->url($business->logo_path)
            : null;
    }

    public function join(MembershipService $memberships, QrCodeService $qr): void
    {
        try {
            $this->membership = $memberships->join(
                $this->business,
                Auth::user(),
            );
        } catch (\Illuminate\Validation\ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->addError('join', $message);
                }
            }

            return;
        }

        session()->flash('status', 'Anda berhasil bergabung sebagai member.');

        $this->redirectRoute('membership.card', $this->membership, navigate: true);
    }
}; ?>

<div class="mx-auto flex w-full max-w-2xl flex-1 flex-col gap-6">
    <div class="overflow-hidden rounded-2xl border border-neutral-200 bg-white dark:border-neutral-700 dark:bg-neutral-900">
        <div class="flex h-24 items-end px-6 pb-4" style="background-color: {{ $brandColor }}">
            @if ($logoUrl)
                <img src="{{ $logoUrl }}" alt="Logo {{ $business->name }}" class="h-14 w-14 rounded-xl bg-white object-cover p-1" />
            @else
                <div class="flex h-14 w-14 items-center justify-center rounded-xl bg-white/20 text-xl font-bold text-white">
                    {{ mb_substr($business->name, 0, 1) }}
                </div>
            @endif
        </div>

        <div class="p-6">
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                Bergabung menjadi member
            </p>
            <flux:heading size="xl" class="mt-1">{{ $business->name }}</flux:heading>

            @if ($business->category)
                <p class="mt-2 text-sm text-neutral-500 dark:text-neutral-400">
                    {{ $business->category->name }}
                </p>
            @endif

            @if ($business->description)
                <p class="mt-4 text-sm leading-relaxed text-neutral-600 dark:text-neutral-300">
                    {{ $business->description }}
                </p>
            @endif

            @if ($business->isActive())
                @if ($membership)
                    <div class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
                        <p class="font-semibold">Anda sudah menjadi member di usaha ini.</p>
                        <p class="mt-1">
                            Nomor member <span class="font-mono font-semibold">{{ $membership->member_number }}</span> ·
                            status {{ $membership->status->label() }}.
                        </p>
                    </div>

                    <flux:button :href="route('membership.card', $membership)" wire:navigate variant="primary" icon="identification" class="mt-4">
                        Lihat kartu member
                    </flux:button>
                @else
                    <p class="mt-5 text-sm text-neutral-500 dark:text-neutral-400">
                        Dengan bergabung, Anda mendapatkan nomor member unik dan kartu digital untuk usaha ini.
                    </p>

                    @error('join')
                        <p class="mt-3 text-sm font-medium text-red-600">{{ $message }}</p>
                    @enderror

                    <flux:button wire:click="join" variant="primary" icon="plus-circle" class="mt-4" wire:loading.attr="disabled">
                        Bergabung sekarang
                    </flux:button>
                @endif
            @else
                <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                    Usaha ini belum aktif menerima member. Silakan coba lagi nanti.
                </div>
            @endif
        </div>
    </div>

    <div class="rounded-xl border border-neutral-200 bg-white p-5 text-sm text-neutral-500 dark:border-neutral-700 dark:bg-neutral-900 dark:text-neutral-400">
        Tautan join untuk dibagikan staff:
        <span class="mt-1 block break-all font-mono text-xs text-neutral-700 dark:text-neutral-200">
            {{ route('membership.join', $business) }}
        </span>
    </div>
</div>
