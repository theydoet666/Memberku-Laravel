<?php

use App\Domain\Membership\Enums\MembershipStatus;
use App\Domain\Membership\MembershipService;
use App\Domain\Loyalty\StampWalletService;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Domain\Transactions\TransactionService;
use App\Models\Business;
use App\Models\Membership;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Business $business;
    public Membership $membership;
    public bool $canManage = false;
    public bool $canManageLoyalty = false;
    public string $targetStatus = '';
    public ?string $reason = null;
    public string $adjustProgramId = '';
    public string $adjustDelta = '';
    public string $adjustReason = '';

    public function mount(Business $business, Membership $membership, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless((int) $membership->business_id === (int) $business->getKey(), 404);
        abort_unless($context->can(Permission::MembershipView), 403);

        $this->business = $business;
        $this->membership = $membership->load(['customer', 'statusHistories.actor']);
        $this->canManage = $context->can(Permission::MembershipManage);
        $this->canManageLoyalty = $context->can(Permission::LoyaltyManage);
    }

    #[Computed]
    public function wallets()
    {
        return $this->membership->loyaltyWallets()
            ->where('business_id', $this->business->getKey())
            ->with('program')
            ->orderBy('loyalty_program_id')
            ->get();
    }

    #[Computed]
    public function stampLedgers()
    {
        return $this->membership->stampLedgers()
            ->where('business_id', $this->business->getKey())
            ->with(['program', 'transaction', 'actor'])
            ->limit(20)
            ->get();
    }

    #[Computed]
    public function activePrograms()
    {
        return $this->business->loyaltyPrograms()
            ->active()
            ->orderBy('priority')
            ->orderBy('id')
            ->get();
    }

    public function adjustStamps(TransactionService $transactions): void
    {
        abort_unless($this->canManageLoyalty, 403);

        $program = $this->business->loyaltyPrograms()->whereKey($this->adjustProgramId)->first();

        if ($program === null) {
            $this->addError('adjustProgramId', 'Pilih program loyalitas terlebih dahulu.');

            return;
        }

        try {
            $transactions->adjustStamps(
                $this->business,
                $this->membership,
                $program,
                (int) $this->adjustDelta,
                $this->adjustReason,
                Auth::user(),
            );
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return;
        }

        $this->reset('adjustDelta', 'adjustReason');
        unset($this->wallets, $this->stampLedgers);

        session()->flash('status', 'Saldo stamp disesuaikan.');
    }

    public function allowedTargets(): array
    {
        return array_values(array_filter(
            MembershipStatus::cases(),
            fn (MembershipStatus $status): bool => $this->membership->status->canTransitionTo($status)
        ));
    }

    public function changeStatus(MembershipService $memberships): void
    {
        abort_unless($this->canManage, 403);

        $targets = $this->allowedTargets();

        $this->validate([
            'targetStatus' => ['required', 'string', 'in:'.implode(',', array_map(fn ($s) => $s->value, $targets))],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->membership = $memberships->changeStatus(
                $this->business,
                $this->membership,
                MembershipStatus::from($this->targetStatus),
                Auth::user(),
                $this->reason,
            );
        } catch (\Illuminate\Validation\ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->addError('status', $message);
                }
            }

            return;
        }

        $this->reset('targetStatus', 'reason');
        $this->membership->load(['customer', 'statusHistories.actor']);

        session()->flash('status', 'Status member diperbarui.');
    }
}; ?>

<div class="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $business->name }}
            </p>
            <flux:heading size="xl" class="mt-1">{{ $membership->customer->name }}</flux:heading>
            <flux:subheading>
                <span class="font-mono">{{ $membership->member_number }}</span> · {{ $membership->status->label() }}
            </flux:subheading>
        </div>

        <flux:button :href="route('business.members', $business)" wire:navigate icon="arrow-left">
            Kembali
        </flux:button>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <div class="grid gap-6 md:grid-cols-2">
        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <h2 class="text-base font-semibold">Detail member</h2>

            <dl class="mt-4 space-y-3 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-neutral-500 dark:text-neutral-400">Nama</dt>
                    <dd class="text-right font-medium">{{ $membership->customer->name }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-neutral-500 dark:text-neutral-400">Email</dt>
                    <dd class="text-right font-medium">{{ $membership->customer->email ?: '—' }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-neutral-500 dark:text-neutral-400">Telepon</dt>
                    <dd class="text-right font-medium">{{ $membership->customer->phone ?: '—' }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-neutral-500 dark:text-neutral-400">Nomor member</dt>
                    <dd class="text-right font-mono font-medium">{{ $membership->member_number }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-neutral-500 dark:text-neutral-400">Bergabung</dt>
                    <dd class="text-right font-medium">{{ $membership->joined_at->format('d M Y H:i') }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-neutral-500 dark:text-neutral-400">Berlaku sampai</dt>
                    <dd class="text-right font-medium">{{ $membership->expires_at?->format('d M Y') ?? 'Tanpa batas' }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-neutral-500 dark:text-neutral-400">Sumber</dt>
                    <dd class="text-right font-medium">{{ $membership->source->label() }}</dd>
                </div>
            </dl>
        </section>

        @if ($canManage)
            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Ubah status</h2>
                <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                    Perubahan status tercatat pada histori dan audit log.
                </p>

                @error('status')
                    <p class="mt-3 text-sm font-medium text-red-600">{{ $message }}</p>
                @enderror

                <form wire:submit="changeStatus" class="mt-4 space-y-4">
                    <flux:select wire:model="targetStatus" label="Status baru">
                        <flux:select.option value="" disabled>Pilih status</flux:select.option>
                        @foreach ($this->allowedTargets() as $target)
                            <flux:select.option value="{{ $target->value }}">{{ $target->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:textarea wire:model="reason" label="Alasan" rows="2" description="Wajib untuk status ditangguhkan, kedaluwarsa, atau dibatalkan." />

                    <flux:button type="submit" variant="primary" class="w-full" wire:loading.attr="disabled">
                        Simpan status
                    </flux:button>
                </form>
            </section>
        @endif
    </div>

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <h2 class="text-base font-semibold">Histori status</h2>

        <div class="mt-4 divide-y divide-neutral-200 dark:divide-neutral-700">
            @forelse ($membership->statusHistories as $history)
                <div class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                    <div>
                        <p class="font-medium">
                            {{ $history->from_status?->label() ?? '—' }}
                            <span class="text-neutral-400">→</span>
                            {{ $history->to_status->label() }}
                        </p>
                        @if ($history->reason)
                            <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">{{ $history->reason }}</p>
                        @endif
                    </div>
                    <div class="text-right">
                        <p class="text-xs text-neutral-500 dark:text-neutral-400">{{ $history->created_at->format('d M Y H:i') }}</p>
                        <p class="text-xs text-neutral-400">{{ $history->actor?->name ?? 'Sistem' }}</p>
                    </div>
                </div>
            @empty
                <p class="py-4 text-sm text-neutral-500 dark:text-neutral-400">Belum ada riwayat perubahan status.</p>
            @endforelse
        </div>
    </section>

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold">Saldo stamp</h2>
                <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">Saldo per program dihitung dari ledger append-only.</p>
            </div>

            <flux:button :href="route('business.transactions.create', $business)" wire:navigate size="sm" icon="plus">
                Transaksi baru
            </flux:button>
        </div>

        <div class="mt-4 grid gap-3 sm:grid-cols-2">
            @forelse ($this->wallets as $wallet)
                <div class="rounded-lg border border-neutral-200 p-4 dark:border-neutral-700">
                    <p class="text-sm font-medium">{{ $wallet->program?->name ?? 'Program #'.$wallet->loyalty_program_id }}</p>
                    <p class="mt-2 text-3xl font-semibold">{{ $wallet->balance_stamps }} <span class="text-sm font-normal text-neutral-500 dark:text-neutral-400">stamp</span></p>
                    <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">
                        Siklus {{ $wallet->cycle_number }} · total earned {{ $wallet->lifetime_earned }}
                    </p>
                </div>
            @empty
                <p class="text-sm text-neutral-500 dark:text-neutral-400">Belum ada saldo stamp untuk member ini.</p>
            @endforelse
        </div>

        @if ($canManageLoyalty)
            <form wire:submit="adjustStamps" class="mt-6 space-y-3 border-t border-neutral-200 pt-4 dark:border-neutral-700">
                <h3 class="text-sm font-semibold">Penyesuaian manual</h3>

                @error('adjustProgramId')
                    <p class="text-sm font-medium text-red-600">{{ $message }}</p>
                @enderror
                @error('stamps')
                    <p class="text-sm font-medium text-red-600">{{ $message }}</p>
                @enderror
                @error('reason')
                    <p class="text-sm font-medium text-red-600">{{ $message }}</p>
                @enderror

                <div class="grid gap-3 sm:grid-cols-3">
                    <flux:select wire:model="adjustProgramId" label="Program">
                        <flux:select.option value="">Pilih program</flux:select.option>
                        @foreach ($this->activePrograms as $program)
                            <flux:select.option value="{{ $program->getKey() }}">{{ $program->name }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:input wire:model="adjustDelta" type="number" step="1" label="Perubahan stamp" placeholder="Contoh: 2 atau -1" />
                    <flux:input wire:model="adjustReason" label="Alasan" required />
                </div>

                <flux:button type="submit" size="sm" wire:loading.attr="disabled">Simpan penyesuaian</flux:button>
            </form>
        @endif
    </section>

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <h2 class="text-base font-semibold">Histori stamp</h2>

        <div class="mt-4 divide-y divide-neutral-200 dark:divide-neutral-700">
            @forelse ($this->stampLedgers as $ledger)
                <div class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                    <div>
                        <p class="font-medium">
                            {{ $ledger->entry_type->label() }}
                            @if ($ledger->program)
                                <span class="font-normal text-neutral-500 dark:text-neutral-400">· {{ $ledger->program->name }}</span>
                            @endif
                        </p>
                        <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">
                            {{ $ledger->posted_at->format('d M Y H:i') }}
                            @if ($ledger->transaction)
                                · {{ $ledger->transaction->transaction_number }}
                            @endif
                            @if ($ledger->reason)
                                · {{ $ledger->reason }}
                            @endif
                        </p>
                    </div>
                    <span class="font-semibold {{ $ledger->stamps_delta >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400' }}">
                        {{ $ledger->stamps_delta > 0 ? '+' : '' }}{{ $ledger->stamps_delta }}
                    </span>
                </div>
            @empty
                <p class="py-4 text-sm text-neutral-500 dark:text-neutral-400">Belum ada pergerakan stamp.</p>
            @endforelse
        </div>
    </section>
</div>
