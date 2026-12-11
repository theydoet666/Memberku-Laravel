<?php

use App\Domain\Tenant\BusinessService;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessStatus;
use App\Models\Business;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public string $search = '';
    public string $statusFilter = '';

    public function mount(): void
    {
        $this->ensureSuperAdmin();
    }

    #[Computed]
    public function businesses()
    {
        return Business::query()
            ->with(['category', 'businessUsers' => fn ($query) => $query->where('role', BusinessRole::Owner->value)->with('user')])
            ->when($this->search !== '', function ($query): void {
                $term = '%'.$this->search.'%';

                $query->where(function ($query) use ($term): void {
                    $query->where('name', 'like', $term)
                        ->orWhere('slug', 'like', $term)
                        ->orWhere('email', 'like', $term);
                });
            })
            ->when($this->statusFilter !== '', fn ($query) => $query->where('status', $this->statusFilter))
            ->latest('id')
            ->limit(200)
            ->get();
    }

    public function changeStatus(int $businessId, string $status, BusinessService $businesses): void
    {
        $this->ensureSuperAdmin();

        $target = BusinessStatus::tryFrom($status);

        if ($target === null) {
            $this->addError('status', 'Status usaha tidak dikenal.');

            return;
        }

        $business = Business::query()->findOrFail($businessId);

        $businesses->changeStatus($business, Auth::user(), $target);

        unset($this->businesses);

        session()->flash('status', 'Status '.$business->name.' diubah menjadi '.$target->label().'.');
    }

    private function ensureSuperAdmin(): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                Platform
            </p>
            <flux:heading size="xl" class="mt-1">Usaha</flux:heading>
            <flux:subheading>Kelola status tenant. Data operasional tenant tidak dibuka dari halaman ini.</flux:subheading>
        </div>

        <flux:button :href="route('platform.dashboard')" wire:navigate icon="arrow-left">
            Dashboard platform
        </flux:button>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-[240px] flex-1">
                <flux:input wire:model.live.debounce.300ms="search" label="Cari" type="search" placeholder="Nama, slug, atau email usaha" />
            </div>

            <div class="w-full sm:w-56">
                <flux:select wire:model.live="statusFilter" label="Status">
                    <flux:select.option value="">Semua status</flux:select.option>
                    @foreach (BusinessStatus::cases() as $status)
                        <flux:select.option value="{{ $status->value }}">{{ $status->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        <div class="mt-5 overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="border-b border-neutral-200 text-xs uppercase tracking-wide text-neutral-500 dark:border-neutral-700 dark:text-neutral-400">
                    <tr>
                        <th class="pb-3 pr-4 font-medium">Usaha</th>
                        <th class="pb-3 pr-4 font-medium">Kategori</th>
                        <th class="pb-3 pr-4 font-medium">Owner</th>
                        <th class="pb-3 pr-4 font-medium">Status</th>
                        <th class="pb-3 font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                    @forelse ($this->businesses as $business)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-medium">{{ $business->name }}</p>
                                <p class="text-xs text-neutral-500 dark:text-neutral-400">{{ $business->slug }}</p>
                            </td>
                            <td class="py-3 pr-4 text-neutral-600 dark:text-neutral-300">
                                {{ $business->category?->name ?? '—' }}
                            </td>
                            <td class="py-3 pr-4 text-neutral-600 dark:text-neutral-300">
                                {{ $business->businessUsers->first()?->user?->name ?? '—' }}
                            </td>
                            <td class="py-3 pr-4">
                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold
                                    {{ $business->status === BusinessStatus::Active ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' : '' }}
                                    {{ $business->status === BusinessStatus::Pending ? 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300' : '' }}
                                    {{ $business->status === BusinessStatus::Suspended ? 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300' : '' }}
                                    {{ $business->status === BusinessStatus::Archived ? 'bg-neutral-200 text-neutral-600 dark:bg-neutral-700 dark:text-neutral-300' : '' }}
                                ">
                                    {{ $business->status->label() }}
                                </span>
                            </td>
                            <td class="py-3">
                                <div class="flex flex-wrap gap-2">
                                    @if ($business->status !== BusinessStatus::Active && ! $business->isArchived())
                                        <flux:button size="sm" variant="primary" wire:click="changeStatus({{ $business->id }}, 'active')" wire:confirm="Aktifkan usaha ini?">
                                            Aktifkan
                                        </flux:button>
                                    @endif

                                    @if ($business->status === BusinessStatus::Active)
                                        <flux:button size="sm" wire:click="changeStatus({{ $business->id }}, 'suspended')" wire:confirm="Tangguhkan usaha ini? Operasi tenant akan diblokir.">
                                            Tangguhkan
                                        </flux:button>
                                    @endif

                                    @if (! $business->isArchived())
                                        <flux:button size="sm" variant="danger" wire:click="changeStatus({{ $business->id }}, 'archived')" wire:confirm="Arsipkan usaha ini? Tindakan ini final.">
                                            Arsipkan
                                        </flux:button>
                                    @else
                                        <span class="text-xs text-neutral-500 dark:text-neutral-400">Final</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-8 text-center text-sm text-neutral-500 dark:text-neutral-400">
                                Tidak ada usaha yang cocok dengan filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
