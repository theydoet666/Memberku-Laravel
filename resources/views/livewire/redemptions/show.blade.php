<?php

use App\Domain\Rewards\RedemptionService;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Models\Business;
use App\Models\RewardRedemption;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Business $business;

    #[Locked]
    public RewardRedemption $redemption;

    public bool $canRedeem = false;
    public string $cancelReason = '';
    public string $actionKey = '';

    public function mount(Business $business, RewardRedemption $redemption, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless((int) $redemption->business_id === (int) $business->getKey(), 404);
        abort_unless(
            $context->can(Permission::RewardRedeem) || $context->can(Permission::RewardManage),
            403,
        );

        $this->business = $business;
        $this->redemption = $redemption->load([
            'reward',
            'membership.customer',
            'program',
            'wallet',
            'token',
            'requester',
            'confirmer',
            'fulfiller',
            'ledgers.program',
        ]);
        $this->canRedeem = true;
        $this->actionKey = (string) Str::uuid();
    }

    public function fulfill(RedemptionService $redemptions): void
    {
        abort_unless($this->canRedeem, 403);

        try {
            $this->redemption = $redemptions->fulfill(
                $this->business,
                $this->redemption,
                Auth::user(),
                $this->actionKey,
            )->load(['reward', 'membership.customer', 'program', 'wallet', 'token', 'requester', 'confirmer', 'fulfiller', 'ledgers.program']);
        } catch (ValidationException $exception) {
            $this->mapErrors($exception);

            return;
        }

        $this->actionKey = (string) Str::uuid();
        session()->flash('status', 'Penukaran ditandai sudah diserahkan.');
    }

    public function cancel(RedemptionService $redemptions): void
    {
        abort_unless($this->canRedeem, 403);

        try {
            $this->redemption = $redemptions->cancel(
                $this->business,
                $this->redemption,
                Auth::user(),
                $this->cancelReason,
                $this->actionKey,
            )->load(['reward', 'membership.customer', 'program', 'wallet', 'token', 'requester', 'confirmer', 'fulfiller', 'ledgers.program']);
        } catch (ValidationException $exception) {
            $this->mapErrors($exception);

            return;
        }

        $this->reset('cancelReason');
        $this->actionKey = (string) Str::uuid();
        session()->flash('status', 'Penukaran dibatalkan. Stamp dan stok dikembalikan bila sudah dipotong.');
    }

    private function mapErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            $target = in_array($field, ['status', 'reason'], true) ? $field : 'status';

            foreach ($messages as $message) {
                $this->addError($target, $message);
            }
        }
    }
}; ?>

<div class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $business->name }} · {{ $redemption->reward?->name }}
            </p>
            <div class="mt-1 flex flex-wrap items-center gap-3">
                <flux:heading size="xl" class="font-mono">{{ $redemption->redemption_number }}</flux:heading>
                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide {{ match ($redemption->status->value) {
                    'confirmed' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
                    'pending' => 'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
                    'fulfilled' => 'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300',
                    default => 'bg-neutral-200 text-neutral-600 dark:bg-neutral-700 dark:text-neutral-300',
                } }}">
                    {{ $redemption->status->label() }}
                </span>
            </div>
            <flux:subheading>
                {{ $redemption->membership?->member_number }} · {{ $redemption->membership?->customer?->name }}
                · {{ $redemption->requested_at->format('d M Y H:i') }}
            </flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('business.redemptions.index', $business)" wire:navigate icon="arrow-left">
                Daftar penukaran
            </flux:button>
            <flux:button :href="route('business.rewards.show', [$business, $redemption->reward])" wire:navigate icon="gift">
                Reward
            </flux:button>
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @error('status')
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
            {{ $message }}
        </div>
    @enderror

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
        <div class="space-y-6">
            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Ringkasan penukaran</h2>

                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    <div class="rounded-lg bg-neutral-50 p-3 dark:bg-neutral-800/60">
                        <dt class="text-xs uppercase tracking-wide text-neutral-500">Reward</dt>
                        <dd class="mt-1 font-medium">{{ $redemption->reward?->name }}</dd>
                    </div>
                    <div class="rounded-lg bg-neutral-50 p-3 dark:bg-neutral-800/60">
                        <dt class="text-xs uppercase tracking-wide text-neutral-500">Mode</dt>
                        <dd class="mt-1 font-medium">{{ $redemption->mode_applied->label() }}</dd>
                    </div>
                    <div class="rounded-lg bg-neutral-50 p-3 dark:bg-neutral-800/60">
                        <dt class="text-xs uppercase tracking-wide text-neutral-500">Stamp dipotong</dt>
                        <dd class="mt-1 font-medium">{{ $redemption->stamps_charged }} stamp</dd>
                    </div>
                    <div class="rounded-lg bg-neutral-50 p-3 dark:bg-neutral-800/60">
                        <dt class="text-xs uppercase tracking-wide text-neutral-500">Stamp dikembalikan</dt>
                        <dd class="mt-1 font-medium">{{ $redemption->stamps_restored }} stamp</dd>
                    </div>
                    <div class="rounded-lg bg-neutral-50 p-3 dark:bg-neutral-800/60">
                        <dt class="text-xs uppercase tracking-wide text-neutral-500">Program</dt>
                        <dd class="mt-1 font-medium">{{ $redemption->program?->name }}</dd>
                    </div>
                    <div class="rounded-lg bg-neutral-50 p-3 dark:bg-neutral-800/60">
                        <dt class="text-xs uppercase tracking-wide text-neutral-500">Saldo wallet saat ini</dt>
                        <dd class="mt-1 font-medium">{{ (int) $redemption->wallet?->balance_stamps }} stamp</dd>
                    </div>
                </dl>

                @if ($redemption->notes)
                    <div class="mt-4 rounded-lg border border-neutral-200 p-3 text-sm dark:border-neutral-700">
                        <p class="text-xs uppercase tracking-wide text-neutral-500">Catatan</p>
                        <p class="mt-1 whitespace-pre-line">{{ $redemption->notes }}</p>
                    </div>
                @endif

                @if ($redemption->cancel_reason)
                    <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
                        <p class="text-xs uppercase tracking-wide">Alasan pembatalan</p>
                        <p class="mt-1">{{ $redemption->cancel_reason }}</p>
                    </div>
                @endif
            </section>

            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Timeline</h2>
                <ol class="mt-4 space-y-3 text-sm">
                    <li class="flex justify-between gap-3">
                        <span>Diminta</span>
                        <span class="text-neutral-500">{{ $redemption->requested_at->format('d M Y H:i') }} · {{ $redemption->requester?->name ?? 'Customer' }}</span>
                    </li>
                    <li class="flex justify-between gap-3">
                        <span>Dikonfirmasi</span>
                        <span class="text-neutral-500">{{ $redemption->confirmed_at?->format('d M Y H:i') ?? '—' }} @if ($redemption->confirmer) · {{ $redemption->confirmer->name }} @endif</span>
                    </li>
                    <li class="flex justify-between gap-3">
                        <span>Diserahkan</span>
                        <span class="text-neutral-500">{{ $redemption->fulfilled_at?->format('d M Y H:i') ?? '—' }} @if ($redemption->fulfiller) · {{ $redemption->fulfiller->name }} @endif</span>
                    </li>
                    <li class="flex justify-between gap-3">
                        <span>Dibatalkan</span>
                        <span class="text-neutral-500">{{ $redemption->cancelled_at?->format('d M Y H:i') ?? '—' }}</span>
                    </li>
                    <li class="flex justify-between gap-3">
                        <span>Kedaluwarsa</span>
                        <span class="text-neutral-500">{{ $redemption->expired_at?->format('d M Y H:i') ?? '—' }}</span>
                    </li>
                </ol>
            </section>

            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Ledger terkait</h2>
                <div class="mt-4 divide-y divide-neutral-200 text-sm dark:divide-neutral-700">
                    @forelse ($redemption->ledgers as $ledger)
                        <div class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <div>
                                <p class="font-medium">{{ $ledger->entry_type->label() }}</p>
                                <p class="text-xs text-neutral-500">{{ $ledger->posted_at->format('d M Y H:i') }} · {{ $ledger->reason }}</p>
                            </div>
                            <div class="text-right">
                                <p class="font-semibold {{ $ledger->stamps_delta >= 0 ? 'text-emerald-600' : 'text-red-600' }}">{{ $ledger->stamps_delta > 0 ? '+' : '' }}{{ $ledger->stamps_delta }}</p>
                                <p class="text-xs text-neutral-500">saldo {{ $ledger->balance_after }}</p>
                            </div>
                        </div>
                    @empty
                        <p class="py-3 text-neutral-500 dark:text-neutral-400">Belum ada ledger; stamp dipotong saat konfirmasi.</p>
                    @endforelse
                </div>
            </section>
        </div>

        <aside class="space-y-6">
            <section class="rounded-xl border border-neutral-200 bg-white p-6 text-sm dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Status token</h2>

                @if ($redemption->token === null)
                    <p class="mt-2 text-neutral-500 dark:text-neutral-400">Tidak ada token QR untuk penukaran ini.</p>
                @else
                    <p class="mt-2">
                        @if ($redemption->token->consumed_at)
                            Sudah digunakan {{ $redemption->token->consumed_at->format('d M Y H:i') }}.
                        @elseif ($redemption->token->expires_at->isPast())
                            Kedaluwarsa {{ $redemption->token->expires_at->format('d M Y H:i') }}.
                        @else
                            Aktif sampai {{ $redemption->token->expires_at->format('d M Y H:i') }}.
                        @endif
                    </p>
                    <p class="mt-1 text-xs text-neutral-500">
                        Token mentah hanya ditampilkan ke customer. Staff tidak dapat melihatnya.
                    </p>
                @endif
            </section>

            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Aksi</h2>

                @if ($redemption->canBeFulfilled())
                    <flux:button class="mt-3 w-full" variant="primary" icon="check" wire:click="fulfill" wire:loading.attr="disabled">
                        Tandai sudah diserahkan
                    </flux:button>
                @endif

                @if ($redemption->canBeCancelled())
                    <div class="mt-4 space-y-2">
                        <flux:textarea wire:model="cancelReason" label="Alasan pembatalan" rows="2" />
                        @error('reason')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                        <flux:button
                            variant="danger"
                            class="w-full"
                            icon="x-mark"
                            wire:click="cancel"
                            wire:loading.attr="disabled"
                            wire:confirm="Batalkan penukaran ini? Stamp dan stok akan dikembalikan bila sudah dipotong."
                        >
                            Batalkan penukaran
                        </flux:button>
                    </div>
                @endif

                @if (! $redemption->canBeFulfilled() && ! $redemption->canBeCancelled())
                    <p class="mt-3 text-neutral-500 dark:text-neutral-400">
                        Status {{ $redemption->status->label() }} bersifat final.
                    </p>
                @endif
            </section>

            <section class="rounded-xl border border-neutral-200 bg-white p-6 text-sm dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Instruksi reward</h2>
                <p class="mt-2 whitespace-pre-line text-neutral-600 dark:text-neutral-300">{{ $redemption->reward?->terms ?: 'Tidak ada instruksi khusus.' }}</p>
            </section>
        </aside>
    </div>
</div>
