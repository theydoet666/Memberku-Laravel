<?php

use App\Domain\Rewards\Enums\RedemptionStatus;
use App\Domain\Rewards\RedemptionService;
use App\Domain\Security\RateLimitGuard;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Models\Business;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Business $business;
    public string $statusFilter = '';
    public string $search = '';
    public string $token = '';
    public string $actionKey = '';

    public function mount(Business $business, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless(
            $context->can(Permission::RewardRedeem) || $context->can(Permission::RewardManage),
            403,
        );

        $this->business = $business;
        $this->actionKey = (string) Str::uuid();
    }

    #[Computed]
    public function redemptions()
    {
        return $this->business->rewardRedemptions()
            ->with(['reward', 'membership.customer', 'confirmer'])
            ->when($this->statusFilter !== '', fn ($query) => $query->where('status', $this->statusFilter))
            ->when($this->search !== '', function ($query): void {
                $term = '%'.trim($this->search).'%';

                $query->where(function ($query) use ($term): void {
                    $query->where('redemption_number', 'like', $term)
                        ->orWhereHas('membership', function ($query) use ($term): void {
                            $query->where('member_number', 'like', $term);
                        })
                        ->orWhereHas('membership.customer', function ($query) use ($term): void {
                            $query->where('name', 'like', $term);
                        });
                });
            })
            ->orderByDesc('requested_at')
            ->limit(100)
            ->get();
    }

    public function confirm(RedemptionService $redemptions): void
    {
        app(RateLimitGuard::class)->attempt(
            'qr-confirm',
            (string) Auth::id().':'.$this->business->getKey(),
            10,
            60,
            'token',
            'Terlalu banyak percobaan konfirmasi token.',
        );

        $this->validate([
            'token' => ['required', 'string', 'max:200'],
        ]);

        try {
            $redemption = $redemptions->confirmByToken(
                $this->business,
                $this->token,
                Auth::user(),
                $this->actionKey,
            );
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $target = $field === 'token' ? 'token' : $field;

                foreach ($messages as $message) {
                    $this->addError($target, $message);
                }
            }

            return;
        } catch (\Illuminate\Auth\Access\AuthorizationException $exception) {
            abort(403);
        }

        $this->reset('token');
        $this->actionKey = (string) Str::uuid();
        session()->flash('status', 'Penukaran '.$redemption->redemption_number.' terkonfirmasi.');

        $this->redirectRoute('business.redemptions.show', [$this->business, $redemption], navigate: true);
    }

    public function statuses(): array
    {
        return RedemptionStatus::cases();
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $business->name }}
            </p>
            <flux:heading size="xl" class="mt-1">Penukaran reward</flux:heading>
            <flux:subheading>Konfirmasi token QR customer atau pantau status penukaran.</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('business.rewards.index', $business)" wire:navigate icon="gift">
                Katalog reward
            </flux:button>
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

    <div class="grid gap-6 lg:grid-cols-[360px_minmax(0,1fr)]">
        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <h2 class="text-base font-semibold">Scan / tempel token</h2>
            <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                Token QR hanya berlaku 2 menit dan sekali pakai. Jangan bagikan token ke pihak lain.
            </p>

            <form wire:submit="confirm" class="mt-4 space-y-3">
                <div>
                    <flux:input
                        wire:model="token"
                        label="Token penukaran"
                        placeholder="Tempel token dari QR customer"
                        autocomplete="off"
                        autofocus
                        required
                    />
                    @error('token')
                        <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                    @error('reward')
                        <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                    @error('business')
                        <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <flux:button type="submit" variant="primary" class="w-full" icon="check" wire:loading.attr="disabled">
                    Konfirmasi penukaran
                </flux:button>
            </form>
        </section>

        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <h2 class="text-base font-semibold">Daftar penukaran</h2>

                <div class="flex flex-wrap gap-2">
                    <flux:select wire:model.live="statusFilter" class="w-44" aria-label="Filter status">
                        <flux:select.option value="">Semua status</flux:select.option>
                        @foreach ($this->statuses() as $status)
                            <flux:select.option value="{{ $status->value }}">{{ $status->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:input wire:model.live.debounce.400ms="search" placeholder="Cari nomor/member/nama" class="w-56" />
                </div>
            </div>

            <div class="mt-4 divide-y divide-neutral-200 dark:divide-neutral-700">
                @forelse ($this->redemptions as $redemption)
                    <div class="flex flex-wrap items-center justify-between gap-3 py-3" wire:key="redemption-{{ $redemption->id }}">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('business.redemptions.show', [$business, $redemption]) }}" wire:navigate class="font-mono text-sm font-medium hover:underline">
                                    {{ $redemption->redemption_number }}
                                </a>
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide {{ match ($redemption->status->value) {
                                    'confirmed' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
                                    'pending' => 'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
                                    'fulfilled' => 'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300',
                                    default => 'bg-neutral-200 text-neutral-600 dark:bg-neutral-700 dark:text-neutral-300',
                                } }}">
                                    {{ $redemption->status->label() }}
                                </span>
                            </div>
                            <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">
                                {{ $redemption->reward?->name }} · {{ $redemption->membership?->member_number }}
                                · {{ $redemption->membership?->customer?->name }}
                            </p>
                            <p class="text-xs text-neutral-400">
                                {{ $redemption->requested_at->format('d M Y H:i') }}
                                @if ($redemption->confirmer)
                                    · dikonfirmasi {{ $redemption->confirmer->name }}
                                @endif
                            </p>
                        </div>

                        <div class="text-right text-xs">
                            <p class="font-semibold">{{ $redemption->stamps_charged }} stamp</p>
                            <flux:button size="sm" :href="route('business.redemptions.show', [$business, $redemption])" wire:navigate>
                                Detail
                            </flux:button>
                        </div>
                    </div>
                @empty
                    <p class="py-6 text-sm text-neutral-500 dark:text-neutral-400">Belum ada penukaran yang cocok.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>
