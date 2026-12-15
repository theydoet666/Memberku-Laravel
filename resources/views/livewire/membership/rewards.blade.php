<?php

use App\Domain\Membership\QrCodeService;
use App\Domain\Rewards\RedemptionService;
use App\Domain\Security\RateLimitGuard;
use App\Models\LoyaltyReward;
use App\Models\Membership;
use App\Models\RewardRedemption;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Membership $membership;

    #[Locked]
    public string $rawToken = '';

    #[Locked]
    public string $tokenExpiresAt = '';

    #[Locked]
    public ?int $activeRedemptionId = null;

    public string $notes = '';

    public function mount(Membership $membership): void
    {
        abort_unless((int) $membership->customer_id === (int) Auth::id(), 404);

        $this->membership = $membership->load('business');
    }

    #[Computed]
    public function rewards()
    {
        return LoyaltyReward::query()
            ->where('business_id', $this->membership->business_id)
            ->where('status', 'active')
            ->with('program')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function redemptions()
    {
        return $this->membership->rewardRedemptions()
            ->with('reward')
            ->limit(30)
            ->get();
    }

    public function qrSvg(string $payload): string
    {
        return app(QrCodeService::class)->svg($payload, 220);
    }

    /**
     * @return array<string, mixed>
     */
    public function eligibility(LoyaltyReward $reward): array
    {
        return app(RedemptionService::class)->eligibility(
            $this->membership->business,
            $this->membership,
            $reward,
        );
    }

    public function requestRedemption(int $rewardId, RedemptionService $redemptions): void
    {
        app(RateLimitGuard::class)->attempt(
            'redemption-request',
            (string) $this->membership->getKey(),
            10,
            60,
            'reward',
            'Terlalu banyak permintaan penukaran.',
        );

        $reward = $this->rewards->firstWhere('id', $rewardId);

        if ($reward === null) {
            abort(404);
        }

        try {
            $result = $redemptions->request(
                $this->membership->business,
                $this->membership,
                $reward,
                Auth::user(),
                (string) Str::uuid(),
                $this->notes === '' ? null : $this->notes,
            );
        } catch (ValidationException $exception) {
            $this->mapErrors($exception);

            return;
        }

        $this->reset('notes');
        $this->showToken(
            $result['redemption'],
            $result['raw_token'],
        );

        unset($this->redemptions);
    }

    public function reissueToken(int $redemptionId, RedemptionService $redemptions): void
    {
        app(RateLimitGuard::class)->attempt(
            'redemption-reissue',
            (string) $this->membership->getKey(),
            10,
            60,
            'token',
            'Terlalu banyak permintaan token.',
        );

        $redemption = $this->membership->rewardRedemptions()
            ->whereKey($redemptionId)
            ->first();

        if ($redemption === null) {
            abort(404);
        }

        try {
            $rawToken = $redemptions->reissueToken(
                $this->membership->business,
                $redemption,
                Auth::user(),
            );
        } catch (ValidationException $exception) {
            $this->mapErrors($exception);

            return;
        }

        $this->showToken($redemption->refresh(), $rawToken);

        unset($this->redemptions);
    }

    public function dismissToken(): void
    {
        $this->reset('rawToken', 'tokenExpiresAt', 'activeRedemptionId');
    }

    private function showToken(RewardRedemption $redemption, ?string $rawToken): void
    {
        if ($rawToken === null) {
            $this->addError('reward', 'Penukaran ini sudah pernah diminta. Terbitkan ulang token untuk menampilkan QR.');

            return;
        }

        $this->activeRedemptionId = (int) $redemption->getKey();
        $this->rawToken = $rawToken;
        $this->tokenExpiresAt = (string) $redemption->token?->expires_at?->format('H:i');
    }

    private function mapErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $this->addError($field, $message);
            }
        }
    }
}; ?>

<div class="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $membership->business->name }}
            </p>
            <flux:heading size="xl" class="mt-1">Tukar stamp</flux:heading>
            <flux:subheading>
                <span class="font-mono">{{ $membership->member_number }}</span> · {{ $membership->customer->name }}
            </flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('membership.history', $membership)" wire:navigate icon="clock">
                Riwayat
            </flux:button>
            <flux:button :href="route('membership.card', $membership)" wire:navigate icon="arrow-left">
                Kembali ke kartu
            </flux:button>
        </div>
    </div>

    @if ($rawToken !== '')
        <section class="rounded-xl border border-emerald-300 bg-emerald-50 p-6 dark:border-emerald-500/40 dark:bg-emerald-500/10">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-emerald-900 dark:text-emerald-200">Tunjukkan QR ini ke kasir</h2>
                    <p class="mt-1 text-sm text-emerald-800 dark:text-emerald-300">
                        Berlaku sampai {{ $tokenExpiresAt }} (2 menit) dan hanya dapat dipakai sekali.
                        Minta staf memindai QR sebelum waktu habis.
                    </p>
                </div>
                <flux:button size="sm" wire:click="dismissToken">Tutup</flux:button>
            </div>

            <div class="mt-4 inline-block rounded-lg bg-white p-3">
                {!! $this->qrSvg($rawToken) !!}
            </div>

            <p class="mt-3 break-all font-mono text-xs text-emerald-900/80 dark:text-emerald-200/80">{{ $rawToken }}</p>

            <p class="mt-2 text-xs text-emerald-800 dark:text-emerald-300">
                Token hanya ditampilkan sekali. Jika kedaluwarsa sebelum dipindai, terbitkan ulang dari daftar penukaran di bawah.
            </p>
        </section>
    @endif

    @error('reward')
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
            {{ $message }}
        </div>
    @enderror
    @error('membership')
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
            {{ $message }}
        </div>
    @enderror

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <h2 class="text-base font-semibold">Katalog reward</h2>
        <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
            Pilih reward yang ingin ditukar. Stamp baru dipotong setelah staf mengonfirmasi QR.
        </p>

        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            @forelse ($this->rewards as $reward)
                @php($eligibility = $this->eligibility($reward))
                <article class="flex flex-col rounded-lg border border-neutral-200 p-4 dark:border-neutral-700" wire:key="reward-{{ $reward->id }}">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h3 class="font-semibold">{{ $reward->name }}</h3>
                            <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">
                                {{ $reward->program?->name }}
                            </p>
                        </div>
                        <span class="rounded-full bg-neutral-100 px-2 py-0.5 text-xs font-semibold dark:bg-neutral-800">
                            {{ $reward->stamp_cost }} stamp
                        </span>
                    </div>

                    @if ($reward->description)
                        <p class="mt-2 text-sm text-neutral-600 dark:text-neutral-300">{{ $reward->description }}</p>
                    @endif

                    <dl class="mt-3 grid grid-cols-2 gap-2 text-xs text-neutral-500 dark:text-neutral-400">
                        <div>
                            <dt>Saldo kamu</dt>
                            <dd class="font-semibold text-neutral-900 dark:text-neutral-100">{{ $eligibility['balance'] }} stamp</dd>
                        </div>
                        <div>
                            <dt>Stok</dt>
                            <dd class="font-semibold text-neutral-900 dark:text-neutral-100">
                                {{ $eligibility['remaining_stock'] === null ? 'Tanpa batas' : $eligibility['remaining_stock'] }}
                            </dd>
                        </div>
                        <div>
                            <dt>Kuota kamu</dt>
                            <dd class="font-semibold text-neutral-900 dark:text-neutral-100">
                                {{ $eligibility['remaining_quota'] === null ? 'Tanpa batas' : $eligibility['remaining_quota'] }}
                            </dd>
                        </div>
                        <div>
                            <dt>Mode</dt>
                            <dd class="font-semibold text-neutral-900 dark:text-neutral-100">{{ $eligibility['mode']->label() }}</dd>
                        </div>
                    </dl>

                    @if ($eligibility['stamp_cost'] > 0)
                        @php($progress = min(100, (int) round(($eligibility['balance'] / $eligibility['stamp_cost']) * 100)))
                        <div class="mt-3">
                            <div class="flex items-center justify-between text-xs text-neutral-500 dark:text-neutral-400">
                                <span>Progres stamp</span>
                                <span>{{ $eligibility['balance'] }} / {{ $eligibility['stamp_cost'] }}</span>
                            </div>
                            <div class="mt-1 h-2 w-full overflow-hidden rounded-full bg-neutral-200 dark:bg-neutral-700" role="progressbar" aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100" aria-label="Progres stamp menuju reward {{ $reward->name }}">
                                <div class="h-full rounded-full bg-indigo-500 transition-all" style="width: {{ $progress }}%"></div>
                            </div>
                        </div>
                    @endif

                    @if ($eligibility['eligible'])
                        <p class="mt-3 rounded-lg bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-200">
                            Memenuhi syarat · akan memotong {{ $eligibility['stamps_to_charge'] }} stamp.
                        </p>
                    @else
                        <ul class="mt-3 list-disc space-y-0.5 rounded-lg bg-amber-50 py-2 pl-7 pr-3 text-xs text-amber-800 dark:bg-amber-500/10 dark:text-amber-200">
                            @foreach ($eligibility['reasons'] as $reason)
                                <li>{{ $reason }}</li>
                            @endforeach
                        </ul>
                    @endif

                    <flux:button
                        class="mt-4 w-full"
                        variant="primary"
                        icon="qr-code"
                        wire:click="requestRedemption({{ $reward->id }})"
                        wire:loading.attr="disabled"
                        :disabled="! $eligibility['eligible']"
                    >
                        Minta penukaran
                    </flux:button>
                </article>
            @empty
                <p class="py-4 text-sm text-neutral-500 dark:text-neutral-400 sm:col-span-2">
                    Belum ada reward aktif dari usaha ini.
                </p>
            @endforelse
        </div>
    </section>

    <section class="rounded-xl border border-neutral-200 bg-white dark:border-neutral-700 dark:bg-neutral-900">
        <h2 class="border-b border-neutral-200 p-6 pb-4 text-base font-semibold dark:border-neutral-700">Penukaran saya</h2>

        <div class="divide-y divide-neutral-200 dark:divide-neutral-700">
            @forelse ($this->redemptions as $redemption)
                <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 text-sm" wire:key="redemption-{{ $redemption->id }}">
                    <div>
                        <p class="font-medium">
                            {{ $redemption->reward?->name }}
                            <span class="ml-1 font-mono text-xs text-neutral-500 dark:text-neutral-400">{{ $redemption->redemption_number }}</span>
                        </p>
                        <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">
                            {{ $redemption->requested_at->format('d M Y H:i') }} · {{ $redemption->status->label() }}
                            @if ($redemption->stamps_charged > 0)
                                · {{ $redemption->stamps_charged }} stamp dipotong
                            @endif
                        </p>
                    </div>

                    @if ($redemption->isPending())
                        <flux:button
                            size="sm"
                            icon="qr-code"
                            wire:click="reissueToken({{ $redemption->id }})"
                            wire:loading.attr="disabled"
                        >
                            Tampilkan QR baru
                        </flux:button>
                    @endif
                </div>
            @empty
                <p class="px-6 py-6 text-sm text-neutral-500 dark:text-neutral-400">Belum ada penukaran.</p>
            @endforelse
        </div>
    </section>
</div>
