<?php

use App\Domain\Membership\MembershipService;
use App\Domain\Membership\QrCodeService;
use App\Models\Membership;
use App\Models\MembershipCard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Membership $membership;
    public ?MembershipCard $card = null;
    public string $code = '';
    public string $qr = '';
    public string $brandColor = '#18181b';
    public ?string $logoUrl = null;

    public function mount(Membership $membership, MembershipService $memberships, QrCodeService $qr): void
    {
        abort_unless((int) $membership->customer_id === (int) Auth::id(), 404);

        $membership->load('business');

        $this->membership = $membership;
        $this->card = $memberships->issueCard($membership);
        $this->code = $this->card->public_code;
        $this->qr = $qr->dataUri($this->code);
        $this->brandColor = $membership->business->brand_color ?: '#18181b';
        $this->logoUrl = $membership->business->logo_path
            ? Storage::disk('public')->url($membership->business->logo_path)
            : null;
    }
}; ?>

<div class="mx-auto flex w-full max-w-md flex-1 flex-col gap-6">
    <div>
        <flux:heading size="xl">Kartu member</flux:heading>
        <flux:subheading>Kartu digital ini hanya untuk identitas, bukan untuk memberi stamp.</flux:subheading>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <div class="overflow-hidden rounded-2xl border border-neutral-200 bg-white shadow-sm dark:border-neutral-700 dark:bg-neutral-900">
        <div class="flex items-center justify-between px-6 py-4" style="background-color: {{ $brandColor }}">
            <div class="flex items-center gap-3">
                @if ($logoUrl)
                    <img src="{{ $logoUrl }}" alt="Logo {{ $membership->business->name }}" class="h-11 w-11 rounded-lg bg-white object-cover p-0.5" />
                @else
                    <div class="flex h-11 w-11 items-center justify-center rounded-lg bg-white/20 text-lg font-bold text-white">
                        {{ mb_substr($membership->business->name, 0, 1) }}
                    </div>
                @endif
                <div class="text-white">
                    <p class="text-sm font-semibold leading-tight">{{ $membership->business->name }}</p>
                    <p class="text-xs opacity-80">MEMBERKU · {{ $membership->business->currency }}</p>
                </div>
            </div>
        </div>

        <div class="p-6">
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">Member</p>
            <p class="mt-1 text-lg font-semibold">{{ $membership->customer->name }}</p>
            <p class="mt-2 font-mono text-2xl font-bold tracking-wide">{{ $membership->member_number }}</p>

            <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                <span class="rounded-full border border-neutral-300 px-2.5 py-0.5 text-xs font-semibold uppercase tracking-wide text-neutral-600 dark:border-neutral-600 dark:text-neutral-300">
                    {{ $membership->status->label() }}
                </span>
                <span class="text-xs text-neutral-500 dark:text-neutral-400">
                    Bergabung {{ $membership->joined_at->format('d M Y') }}
                </span>
            </div>

            <div class="mt-6 flex flex-col items-center gap-3">
                <div class="rounded-xl border border-neutral-200 bg-white p-3 dark:border-neutral-700">
                    <img src="{{ $qr }}" alt="QR identitas member" class="h-56 w-56" />
                </div>
                <p class="max-w-xs text-center text-xs leading-relaxed text-neutral-500 dark:text-neutral-400">
                    Tunjukkan kode QR ini kepada staff usaha untuk pencarian member.
                    Kode ini tidak memberikan stamp atau reward apa pun.
                </p>
            </div>
        </div>
    </div>

    <div class="flex flex-wrap gap-2">
        <flux:button :href="route('membership.rewards', $membership)" wire:navigate icon="gift">
            Tukar stamp
        </flux:button>
        <flux:button :href="route('membership.history', $membership)" wire:navigate icon="clock">
            Riwayat transaksi
        </flux:button>
        <flux:button :href="route('dashboard')" wire:navigate icon="arrow-left">
            Kembali ke akun saya
        </flux:button>
    </div>
</div>
