<?php

use App\Models\Membership;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Membership $membership;

    public function mount(Membership $membership): void
    {
        abort_unless((int) $membership->customer_id === (int) Auth::id(), 404);

        $this->membership = $membership->load('business');
    }

    #[Computed]
    public function wallets()
    {
        return $this->membership->loyaltyWallets()
            ->active()
            ->with('program')
            ->orderBy('loyalty_program_id')
            ->get();
    }

    #[Computed]
    public function transactions()
    {
        return $this->membership->transactions()
            ->with('items')
            ->limit(30)
            ->get();
    }

    #[Computed]
    public function ledgers()
    {
        return $this->membership->stampLedgers()
            ->with(['program', 'transaction'])
            ->limit(30)
            ->get();
    }
}; ?>

<div class="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $membership->business->name }}
            </p>
            <flux:heading size="xl" class="mt-1">Riwayat transaksi</flux:heading>
            <flux:subheading>
                <span class="font-mono">{{ $membership->member_number }}</span> · {{ $membership->customer->name }}
            </flux:subheading>
        </div>

        <flux:button :href="route('membership.card', $membership)" wire:navigate icon="arrow-left">
            Kembali ke kartu
        </flux:button>
    </div>

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <h2 class="text-base font-semibold">Saldo stamp</h2>

        <div class="mt-4 grid gap-3 sm:grid-cols-2">
            @forelse ($this->wallets as $wallet)
                <div class="rounded-lg border border-neutral-200 p-4 dark:border-neutral-700">
                    <p class="text-sm font-medium">{{ $wallet->program?->name ?? 'Program loyalitas' }}</p>
                    <p class="mt-2 text-3xl font-semibold">{{ $wallet->balance_stamps }} <span class="text-sm font-normal text-neutral-500 dark:text-neutral-400">stamp</span></p>

                    @if ($wallet->nextExpiry())
                        <p class="mt-2 text-xs text-amber-700 dark:text-amber-300">
                            Stamp berikutnya kedaluwarsa {{ $wallet->nextExpiry()->timezone('Asia/Jakarta')->format('d M Y') }}
                        </p>
                    @endif
                </div>
            @empty
                <p class="text-sm text-neutral-500 dark:text-neutral-400">Belum ada stamp.</p>
            @endforelse
        </div>
    </section>

    <section class="rounded-xl border border-neutral-200 bg-white dark:border-neutral-700 dark:bg-neutral-900">
        <h2 class="border-b border-neutral-200 p-6 pb-4 text-base font-semibold dark:border-neutral-700">Transaksi</h2>

        <div class="divide-y divide-neutral-200 dark:divide-neutral-700">
            @forelse ($this->transactions as $transaction)
                <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 text-sm">
                    <div>
                        <p class="font-mono font-medium">{{ $transaction->transaction_number }}</p>
                        <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">
                            {{ $transaction->occurred_at->format('d M Y H:i') }} · {{ $transaction->items->count() }} item
                        </p>
                    </div>
                    <div class="text-right">
                        <p class="font-medium">{{ $transaction->currency }} {{ number_format((float) $transaction->total_amount, 0, ',', '.') }}</p>
                        <p class="text-xs text-neutral-500 dark:text-neutral-400">{{ $transaction->status->label() }}</p>
                    </div>
                </div>
            @empty
                <p class="px-6 py-6 text-sm text-neutral-500 dark:text-neutral-400">Belum ada transaksi.</p>
            @endforelse
        </div>
    </section>

    <section class="rounded-xl border border-neutral-200 bg-white dark:border-neutral-700 dark:bg-neutral-900">
        <h2 class="border-b border-neutral-200 p-6 pb-4 text-base font-semibold dark:border-neutral-700">Pergerakan stamp</h2>

        <div class="divide-y divide-neutral-200 dark:divide-neutral-700">
            @forelse ($this->ledgers as $ledger)
                <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 text-sm">
                    <div>
                        <p class="font-medium">{{ $ledger->entry_type->label() }}@if ($ledger->program) <span class="font-normal text-neutral-500 dark:text-neutral-400">· {{ $ledger->program->name }}</span>@endif</p>
                        <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">
                            {{ $ledger->posted_at->format('d M Y H:i') }}
                            @if ($ledger->transaction)
                                · {{ $ledger->transaction->transaction_number }}
                            @endif
                        </p>
                    </div>
                    <span class="font-semibold {{ $ledger->stamps_delta >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400' }}">
                        {{ $ledger->stamps_delta > 0 ? '+' : '' }}{{ $ledger->stamps_delta }}
                    </span>
                </div>
            @empty
                <p class="px-6 py-6 text-sm text-neutral-500 dark:text-neutral-400">Belum ada pergerakan stamp.</p>
            @endforelse
        </div>
    </section>
</div>
