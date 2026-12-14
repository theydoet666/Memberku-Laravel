<?php

use App\Domain\Membership\MembershipService;
use App\Domain\Membership\QrCodeService;
use App\Domain\Reporting\ReportingService;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Models\Business;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    public Business $business;
    public bool $canManage = false;
    public string $search = '';
    public string $segment = 'all';
    public string $identifier = '';

    public function mount(Business $business, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless($context->can(Permission::MembershipView), 403);

        $this->business = $business;
        $this->canManage = $context->can(Permission::MembershipManage);
    }

    #[Computed]
    public function members()
    {
        return app(ReportingService::class)
            ->memberSegmentQuery($this->business, $this->segment, $this->search)
            ->paginate(20);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        unset($this->members);
    }

    public function updatedSegment(): void
    {
        $this->resetPage();
        unset($this->members);
    }

    public function joinByStaff(MembershipService $memberships): void
    {
        $this->authorizeManage();

        $this->validate([
            'identifier' => ['required', 'string', 'max:190'],
        ]);

        try {
            $membership = $memberships->joinByStaff(
                $this->business,
                Auth::user(),
                $this->identifier,
            );
        } catch (\Illuminate\Validation\ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->addError('identifier', $message);
                }
            }

            return;
        }

        $this->reset('identifier');
        unset($this->members);

        session()->flash('status', 'Member '.$membership->member_number.' berhasil ditambahkan.');
    }

    public function joinQr(): string
    {
        return app(QrCodeService::class)->dataUri(route('membership.join', $this->business));
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage, 403);
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $business->name }}
            </p>
            <flux:heading size="xl" class="mt-1">Members</flux:heading>
            <flux:subheading>Daftar member usaha ini. Data customer hanya dari usaha ini.</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($canManage)
                <flux:button :href="route('business.members.import', $business)" wire:navigate icon="arrow-up-tray">
                    Import CSV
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

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-base font-semibold">Daftar member</h2>
                <span class="text-xs text-neutral-500 dark:text-neutral-400">{{ $this->members->total() }} member</span>
            </div>

            <div class="mt-4 grid gap-3 sm:grid-cols-[minmax(0,1fr)_200px]">
                <flux:input wire:model.live.debounce.300ms="search" placeholder="Cari nama, email, HP, atau nomor member..." icon="magnifying-glass" />
                <select wire:model.live="segment" class="rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm dark:border-neutral-700 dark:bg-neutral-800">
                    <option value="all">Semua segmen</option>
                    <option value="active">Member aktif</option>
                    <option value="with_stamps">Punya saldo stamp</option>
                    <option value="no_transactions">Belum pernah transaksi</option>
                    <option value="new_30d">Bergabung 30 hari terakhir</option>
                </select>
            </div>

            <div class="mt-4 divide-y divide-neutral-200 dark:divide-neutral-700">
                @forelse ($this->members as $membership)
                    <a href="{{ route('business.members.show', [$business, $membership]) }}" wire:navigate class="flex flex-wrap items-center justify-between gap-3 py-4">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="text-sm font-medium">{{ $membership->customer->name }}</p>
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide {{ $membership->status->isActive() ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' : 'bg-neutral-200 text-neutral-600 dark:bg-neutral-700 dark:text-neutral-300' }}">
                                    {{ $membership->status->label() }}
                                </span>
                            </div>
                            <p class="mt-1 font-mono text-xs text-neutral-500 dark:text-neutral-400">{{ $membership->member_number }}</p>
                            <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">
                                {{ $membership->customer->email ?: '—' }} · {{ $membership->customer->phone ?: 'tanpa telepon' }}
                            </p>
                        </div>
                        <span class="text-xs text-neutral-500 dark:text-neutral-400">
                            {{ $membership->joined_at->format('d M Y') }}
                        </span>
                    </a>
                @empty
                    <p class="py-6 text-sm text-neutral-500 dark:text-neutral-400">
                        Belum ada member{{ $search !== '' ? ' yang cocok dengan pencarian' : '' }}.
                    </p>
                @endforelse
            </div>

            <div class="mt-4">
                {{ $this->members->links() }}
            </div>
        </section>

        <div class="space-y-6">
            @if ($canManage)
                <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                    <h2 class="text-base font-semibold">Daftarkan member</h2>
                    <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                        Akun customer harus sudah terdaftar di MEMBERKU. Masukkan email atau nomor HP.
                    </p>

                    <form wire:submit="joinByStaff" class="mt-4 space-y-4">
                        <flux:input wire:model="identifier" label="Email atau nomor HP" type="text" required placeholder="customer@email.test" />
                        @error('identifier')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror

                        <flux:button type="submit" variant="primary" icon="user-plus" class="w-full" wire:loading.attr="disabled">
                            Daftarkan
                        </flux:button>
                    </form>
                </section>
            @endif

            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Ajak member</h2>
                <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                    Bagikan tautan atau QR ini agar customer bergabung sendiri.
                </p>

                <div class="mt-4 flex flex-col items-center gap-3">
                    <img src="{{ $this->joinQr() }}" alt="QR join {{ $business->name }}" class="h-40 w-40 rounded-lg border border-neutral-200 dark:border-neutral-700" />
                    <p class="break-all rounded-lg bg-neutral-50 px-3 py-2 text-center font-mono text-xs text-neutral-600 dark:bg-neutral-800 dark:text-neutral-300">
                        {{ route('membership.join', $business) }}
                    </p>
                </div>
            </section>
        </div>
    </div>
</div>
