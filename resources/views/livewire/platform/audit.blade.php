<?php

use App\Domain\Audit\AuditQueryService;
use App\Models\Business;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    public string $businessId = '';
    public string $action = '';
    public string $dateFrom = '';
    public string $dateTo = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function businesses()
    {
        return Business::query()->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function logs()
    {
        return app(AuditQueryService::class)
            ->forPlatform(
                $this->businessId !== '' ? (int) $this->businessId : null,
                $this->action,
                $this->dateFrom,
                $this->dateTo,
            )
            ->paginate(25);
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                Platform Super Admin
            </p>
            <flux:heading size="xl" class="mt-1">Audit Log Platform</flux:heading>
            <flux:subheading>Log aktivitas lintas platform & tenant untuk pengawasan Super Admin (hanya baca).</flux:subheading>
        </div>

        <flux:button :href="route('platform.dashboard')" wire:navigate icon="arrow-left">
            Super Admin
        </flux:button>
    </div>

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label class="mb-1 block text-xs font-medium text-neutral-700 dark:text-neutral-300">Usaha</label>
                <select wire:model.live="businessId" class="w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm dark:border-neutral-700 dark:bg-neutral-800">
                    <option value="">Semua usaha / platform</option>
                    @foreach ($this->businesses as $business)
                        <option value="{{ $business->id }}">{{ $business->name }}</option>
                    @endforeach
                </select>
            </div>
            <flux:input wire:model.live.debounce.300ms="action" label="Filter action" placeholder="platform. / business." />
            <flux:input type="date" wire:model.live="dateFrom" label="Dari tanggal" />
            <flux:input type="date" wire:model.live="dateTo" label="Sampai tanggal" />
        </div>

        <div class="mt-6 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-neutral-200 text-xs uppercase text-neutral-500 dark:border-neutral-700">
                    <tr>
                        <th class="py-2 pr-4">Waktu (UTC)</th>
                        <th class="py-2 pr-4">Usaha</th>
                        <th class="py-2 pr-4">Action</th>
                        <th class="py-2 pr-4">Actor</th>
                        <th class="py-2">Metadata</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                    @forelse ($this->logs as $log)
                        <tr>
                            <td class="py-3 pr-4 font-mono text-xs text-neutral-500">{{ $log->created_at?->format('d M Y H:i:s') }}</td>
                            <td class="py-3 pr-4 text-xs">{{ $log->business?->name ?? 'Platform' }}</td>
                            <td class="py-3 pr-4 font-mono text-xs font-semibold">{{ $log->action }}</td>
                            <td class="py-3 pr-4 text-xs">{{ $log->actor?->name ?? 'Sistem' }}</td>
                            <td class="py-3 font-mono text-xs text-neutral-500">{{ $log->metadata ? json_encode($log->metadata, JSON_UNESCAPED_UNICODE) : '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 text-center text-sm text-neutral-500">Belum ada log audit.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $this->logs->links() }}
        </div>
    </section>
</div>
