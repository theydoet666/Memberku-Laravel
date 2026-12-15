<?php

use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Domain\Transactions\Enums\TransactionStatus;
use App\Domain\Transactions\Exceptions\ReversalRequiresReviewException;
use App\Domain\Transactions\TransactionService;
use App\Models\Business;
use App\Models\Transaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Business $business;
    #[Locked]
    public Transaction $transaction;
    public bool $canCreate = false;
    public bool $canVoid = false;
    public string $voidReason = '';
    public string $refundAmount = '';
    public string $refundReason = '';
    public string $actionKey = '';

    public function mount(Business $business, Transaction $transaction, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless((int) $transaction->business_id === (int) $business->getKey(), 404);
        abort_unless($context->can(Permission::TransactionView), 403);

        $this->business = $business;
        $this->transaction = $transaction->load([
            'membership.customer',
            'items',
            'recorder',
            'ledgers.program',
            'ledgers.wallet',
        ]);
        $this->canCreate = $context->can(Permission::TransactionCreate);
        $this->canVoid = $context->can(Permission::TransactionVoid);
        $this->actionKey = (string) Str::uuid();
    }

    public function complete(TransactionService $transactions): void
    {
        abort_unless($this->canCreate, 403);

        try {
            $this->transaction = $transactions->complete(
                $this->business,
                $this->transaction,
                Auth::user(),
                $this->actionKey,
            )->load(['membership.customer', 'items', 'recorder', 'ledgers.program', 'ledgers.wallet']);
        } catch (ValidationException $exception) {
            $this->mapErrors($exception);

            return;
        }

        $this->actionKey = (string) Str::uuid();
        session()->flash('status', 'Transaksi diselesaikan dan stamp dihitung.');
    }

    public function void(TransactionService $transactions): void
    {
        abort_unless($this->canVoid, 403);

        try {
            $this->transaction = $transactions->void(
                $this->business,
                $this->transaction,
                Auth::user(),
                $this->voidReason,
                $this->actionKey,
            )->load(['membership.customer', 'items', 'recorder', 'ledgers.program', 'ledgers.wallet']);
        } catch (ReversalRequiresReviewException $exception) {
            $this->addError('voidReason', $exception->getMessage());

            return;
        } catch (ValidationException $exception) {
            $this->mapErrors($exception);

            return;
        }

        $this->reset('voidReason');
        $this->actionKey = (string) Str::uuid();
        session()->flash('status', 'Transaksi dibatalkan dan stamp dibalik.');
    }

    public function refund(TransactionService $transactions): void
    {
        abort_unless($this->canVoid, 403);

        try {
            $this->transaction = $transactions->refund(
                $this->business,
                $this->transaction,
                Auth::user(),
                $this->refundAmount,
                $this->refundReason,
                $this->actionKey,
            )->load(['membership.customer', 'items', 'recorder', 'ledgers.program', 'ledgers.wallet']);
        } catch (ReversalRequiresReviewException $exception) {
            $this->addError('refundReason', $exception->getMessage());

            return;
        } catch (ValidationException $exception) {
            $this->mapErrors($exception);

            return;
        }

        $this->reset('refundAmount', 'refundReason');
        $this->actionKey = (string) Str::uuid();
        session()->flash('status', 'Refund dicatat dan stamp disesuaikan.');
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

<div class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $business->name }}
            </p>
            <flux:heading size="xl" class="mt-1 font-mono">{{ $transaction->transaction_number }}</flux:heading>
            <flux:subheading>
                {{ $transaction->occurred_at->format('d M Y H:i') }} ·
                {{ $transaction->membership->customer->name }} ·
                {{ $transaction->status->label() }}
            </flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('business.members.show', [$business, $transaction->membership])" wire:navigate icon="identification">
                Member
            </flux:button>
            <flux:button :href="route('business.transactions.index', $business)" wire:navigate icon="arrow-left">
                Kembali
            </flux:button>
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-xl border border-neutral-200 bg-white p-6 lg:col-span-2 dark:border-neutral-700 dark:bg-neutral-900">
            <h2 class="text-base font-semibold">Item</h2>

            <div class="mt-4 divide-y divide-neutral-200 dark:divide-neutral-700">
                @foreach ($transaction->items as $item)
                    <div class="flex flex-wrap items-start justify-between gap-3 py-3 text-sm">
                        <div>
                            <p class="font-medium">{{ $item->item_name }}</p>
                            <p class="text-xs text-neutral-500 dark:text-neutral-400">
                                {{ $item->item_code ?: '—' }} · {{ $item->item_type->label() }}
                            </p>
                        </div>
                        <div class="text-right">
                            <p>{{ rtrim(rtrim((string) $item->quantity, '0'), '.') }} × {{ number_format((float) $item->unit_price, 0, ',', '.') }}</p>
                            <p class="font-medium">{{ number_format((float) $item->line_total, 0, ',', '.') }}</p>
                        </div>
                    </div>
                @endforeach
            </div>

            <dl class="mt-4 space-y-2 border-t border-neutral-200 pt-4 text-sm dark:border-neutral-700">
                <div class="flex justify-between"><dt class="text-neutral-500 dark:text-neutral-400">Subtotal</dt><dd>{{ number_format((float) $transaction->subtotal, 0, ',', '.') }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500 dark:text-neutral-400">Diskon</dt><dd>− {{ number_format((float) $transaction->discount_amount, 0, ',', '.') }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500 dark:text-neutral-400">Pajak</dt><dd>{{ number_format((float) $transaction->tax_amount, 0, ',', '.') }}</dd></div>
                <div class="flex justify-between border-t border-neutral-200 pt-2 text-base font-semibold dark:border-neutral-700">
                    <dt>Total</dt>
                    <dd>{{ $transaction->currency }} {{ number_format((float) $transaction->total_amount, 0, ',', '.') }}</dd>
                </div>
                @if ((float) $transaction->refunded_amount > 0)
                    <div class="flex justify-between text-amber-700 dark:text-amber-300">
                        <dt>Sudah direfund</dt>
                        <dd>{{ number_format((float) $transaction->refunded_amount, 0, ',', '.') }}</dd>
                    </div>
                @endif
            </dl>

            @if ($transaction->notes)
                <p class="mt-4 rounded-lg bg-neutral-50 p-3 text-sm text-neutral-600 dark:bg-neutral-800/60 dark:text-neutral-300">{{ $transaction->notes }}</p>
            @endif
        </section>

        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <h2 class="text-base font-semibold">Stamp</h2>

            @if ($transaction->rule_snapshot)
                <div class="mt-4 space-y-3">
                    @foreach ($transaction->rule_snapshot['programs'] ?? [] as $program)
                        <div class="rounded-lg border border-neutral-200 p-3 text-sm dark:border-neutral-700">
                            <p class="font-medium">{{ $program['program']['name'] ?? 'Program #'.$program['program_id'] }}</p>
                            <p class="mt-1 text-2xl font-semibold">{{ $program['evaluation']['stamps'] ?? 0 }} <span class="text-sm font-normal text-neutral-500 dark:text-neutral-400">stamp</span></p>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="mt-3 text-sm text-neutral-500 dark:text-neutral-400">Stamp belum dihitung sampai transaksi diselesaikan.</p>
            @endif

            @if ($transaction->reversed_stamps > 0)
                <p class="mt-4 text-sm text-amber-700 dark:text-amber-300">
                    {{ $transaction->reversed_stamps }} stamp sudah dibalik karena void/refund.
                </p>
            @endif

            <dl class="mt-4 space-y-2 border-t border-neutral-200 pt-4 text-xs text-neutral-500 dark:border-neutral-700 dark:text-neutral-400">
                <div class="flex justify-between"><dt>Dicatat oleh</dt><dd>{{ $transaction->recorder?->name ?? '—' }}</dd></div>
                <div class="flex justify-between"><dt>Dibuat</dt><dd>{{ $transaction->created_at->format('d M Y H:i') }}</dd></div>
                @if ($transaction->completed_at)
                    <div class="flex justify-between"><dt>Selesai</dt><dd>{{ $transaction->completed_at->format('d M Y H:i') }}</dd></div>
                @endif
            </dl>
        </section>
    </div>

    @if ($transaction->ledgers->isNotEmpty())
        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <h2 class="text-base font-semibold">Ledger stamp terkait</h2>

            <div class="mt-4 divide-y divide-neutral-200 dark:divide-neutral-700">
                @foreach ($transaction->ledgers as $ledger)
                    <div class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                        <div>
                            <p class="font-medium">{{ $ledger->entry_type->label() }} · {{ $ledger->program?->name }}</p>
                            <p class="text-xs text-neutral-500 dark:text-neutral-400">{{ $ledger->posted_at->format('d M Y H:i') }}{{ $ledger->reason ? ' · '.$ledger->reason : '' }}</p>
                        </div>
                        <span class="font-semibold {{ $ledger->stamps_delta >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400' }}">
                            {{ $ledger->stamps_delta > 0 ? '+' : '' }}{{ $ledger->stamps_delta }}
                        </span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if ($transaction->isDraft() && $canCreate)
        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <h2 class="text-base font-semibold">Selesaikan transaksi</h2>
            <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">Stamp akan dihitung dari program aktif pada waktu transaksi.</p>

            <div class="mt-4">
                <flux:button wire:click="complete" variant="primary" wire:loading.attr="disabled" icon="check">
                    Simpan & selesaikan
                </flux:button>
            </div>
        </section>
    @endif

    @if ($transaction->canBeReversed() && $canVoid)
        <div class="grid gap-6 md:grid-cols-2">
            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Void transaksi</h2>
                <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">Membatalkan seluruh transaksi dan membalik stamp yang masih tersisa.</p>

                @error('voidReason')
                    <p class="mt-2 text-sm font-medium text-red-600">{{ $message }}</p>
                @enderror

                <form wire:submit="void" class="mt-4 space-y-3">
                    <flux:textarea wire:model="voidReason" label="Alasan void" rows="2" required />
                    <flux:button type="submit" variant="danger" wire:loading.attr="disabled">Void</flux:button>
                </form>
            </section>

            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Refund</h2>
                <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">Refund sebagian membalik stamp secara proporsional.</p>

                @error('refundAmount')
                    <p class="mt-2 text-sm font-medium text-red-600">{{ $message }}</p>
                @enderror
                @error('refundReason')
                    <p class="mt-2 text-sm font-medium text-red-600">{{ $message }}</p>
                @enderror

                <form wire:submit="refund" class="mt-4 space-y-3">
                    <flux:input wire:model="refundAmount" type="number" step="0.01" min="0" label="Nominal refund ({{ $transaction->currency }})" required />
                    <flux:textarea wire:model="refundReason" label="Alasan refund" rows="2" required />
                    <flux:button type="submit" wire:loading.attr="disabled">Catat refund</flux:button>
                </form>
            </section>
        </div>
    @endif
</div>
