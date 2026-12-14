<?php

use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Domain\Transactions\Enums\TransactionStatus;
use App\Models\Business;
use App\Models\Transaction;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    public Business $business;
    public bool $canCreate = false;
    public string $search = '';
    public string $status = '';

    public function mount(Business $business, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless($context->can(Permission::TransactionView), 403);

        $this->business = $business;
        $this->canCreate = $context->can(Permission::TransactionCreate);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function transactions()
    {
        return $this->business->transactions()
            ->with(['membership.customer', 'recorder'])
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->when(trim($this->search) !== '', function ($query): void {
                $term = '%'.trim($this->search).'%';

                $query->where(function ($query) use ($term): void {
                    $query->where('transaction_number', 'like', $term)
                        ->orWhereHas('membership', function ($query) use ($term): void {
                            $query->where('member_number', 'like', $term)
                                ->orWhereHas('customer', fn ($query) => $query->where('name', 'like', $term));
                        });
                });
            })
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(15);
    }

    public function statusOptions(): array
    {
        return TransactionStatus::cases();
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $business->name }}
            </p>
            <flux:heading size="xl" class="mt-1">Transaksi</flux:heading>
            <flux:subheading>Catat transaksi member dan stamp yang diperoleh secara otomatis.</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($canCreate)
                <flux:button :href="route('business.transactions.create', $business)" variant="primary" wire:navigate icon="plus">
                    Transaksi baru
                </flux:button>
            @endif
            <flux:button :href="route('business.dashboard', $business)" wire:navigate icon="arrow-left">
                Dashboard
            </flux:button>
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <section class="rounded-xl border border-neutral-200 bg-white dark:border-neutral-700 dark:bg-neutral-900">
        <div class="flex flex-wrap gap-3 border-b border-neutral-200 p-4 dark:border-neutral-700">
            <div class="min-w-56 flex-1">
                <flux:input wire:model.live.debounce.300ms="search" placeholder="Cari nomor transaksi, member, atau nama" icon="magnifying-glass" />
            </div>

            <flux:select wire:model.live="status" class="w-full sm:w-52">
                <flux:select.option value="">Semua status</flux:select.option>
                @foreach ($this->statusOptions() as $option)
                    <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="divide-y divide-neutral-200 dark:divide-neutral-700">
            @forelse ($this->transactions as $transaction)
                <a
                    href="{{ route('business.transactions.show', [$business, $transaction]) }}"
                    wire:navigate
                    class="flex flex-wrap items-center justify-between gap-3 px-4 py-4 text-sm hover:bg-neutral-50 dark:hover:bg-neutral-800/60"
                >
                    <div class="min-w-0">
                        <p class="font-mono font-medium">{{ $transaction->transaction_number }}</p>
                        <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">
                            {{ $transaction->occurred_at->format('d M Y H:i') }} ·
                            {{ $transaction->membership->customer->name }} ·
                            {{ $transaction->membership->member_number }}
                        </p>
                    </div>

                    <div class="flex items-center gap-4">
                        <span class="font-medium">{{ $transaction->currency }} {{ number_format((float) $transaction->total_amount, 0, ',', '.') }}</span>
                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold
                            @switch($transaction->status)
                                @case(TransactionStatus::Completed) bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300 @break
                                @case(TransactionStatus::Draft) bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300 @break
                                @case(TransactionStatus::Voided) bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300 @break
                                @default bg-neutral-100 text-neutral-600 dark:bg-neutral-700 dark:text-neutral-300
                            @endswitch">
                            {{ $transaction->status->label() }}
                        </span>
                    </div>
                </a>
            @empty
                <p class="px-4 py-8 text-sm text-neutral-500 dark:text-neutral-400">
                    Belum ada transaksi yang cocok.
                </p>
            @endforelse
        </div>

        @if ($this->transactions->hasPages())
            <div class="border-t border-neutral-200 p-4 dark:border-neutral-700">
                {{ $this->transactions->links() }}
            </div>
        @endif
    </section>
</div>
