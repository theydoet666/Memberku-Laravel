<?php

use App\Domain\Audit\AuditQueryService;
use App\Domain\Reporting\ReportFilters;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Models\Business;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    public Business $business;
    public string $dateFrom = '';
    public string $dateTo = '';
    public string $staffUserId = '';
    public string $search = '';

    public function mount(Business $business, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless($context->can(Permission::AuditView), 403);

        $this->business = $business;
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function staffMembers()
    {
        return $this->business->businessUsers()->with('user:id,name')->get()->pluck('user')->filter()->unique('id')->values();
    }

    #[Computed]
    public function logs()
    {
        $filters = ReportFilters::fromArray([
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'staff_user_id' => $this->staffUserId,
        ]);

        return app(AuditQueryService::class)
            ->forBusiness($this->business, $filters, null, $this->search)
            ->paginate(25);
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $business->name }}
            </p>
            <flux:heading size="xl" class="mt-1">Audit Log Usaha</flux:heading>
            <flux:subheading>Catatan aktivitas append-only khusus usaha ini (hanya baca untuk Owner & Manager).</flux:subheading>
        </div>

        <flux:button :href="route('business.reports.index', $business)" wire:navigate icon="arrow-left">
            Laporan
        </flux:button>
    </div>

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <flux:input type="date" wire:model.live="dateFrom" label="Dari tanggal" />
            <flux:input type="date" wire:model.live="dateTo" label="Sampai tanggal" />
            <div>
                <label class="mb-1 block text-xs font-medium text-neutral-700 dark:text-neutral-300">Actor</label>
                <select wire:model.live="staffUserId" class="w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm dark:border-neutral-700 dark:bg-neutral-800">
                    <option value="">Semua actor</option>
                    @foreach ($this->staffMembers as $staff)
                        <option value="{{ $staff->id }}">{{ $staff->name }}</option>
                    @endforeach
                </select>
            </div>
            <flux:input wire:model.live.debounce.300ms="search" label="Cari action / subject" placeholder="transaction.completed..." />
        </div>

        <div class="mt-6 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-neutral-200 text-xs uppercase text-neutral-500 dark:border-neutral-700">
                    <tr>
                        <th class="py-2 pr-4">Waktu ({{ $business->timezone }})</th>
                        <th class="py-2 pr-4">Action</th>
                        <th class="py-2 pr-4">Actor</th>
                        <th class="py-2 pr-4">Subject</th>
                        <th class="py-2">Metadata</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                    @forelse ($this->logs as $log)
                        <tr>
                            <td class="py-3 pr-4 font-mono text-xs text-neutral-500">
                                {{ $log->created_at?->copy()->setTimezone($business->timezone ?: 'Asia/Jakarta')->format('d M Y H:i:s') }}
                            </td>
                            <td class="py-3 pr-4 font-mono text-xs font-semibold">{{ $log->action }}</td>
                            <td class="py-3 pr-4 text-xs">{{ $log->actor?->name ?? 'Sistem' }}</td>
                            <td class="py-3 pr-4 font-mono text-xs text-neutral-500">
                                {{ $log->subject_type ? class_basename($log->subject_type).'#'.$log->subject_id : '—' }}
                            </td>
                            <td class="py-3 font-mono text-xs text-neutral-500">
                                {{ $log->metadata ? json_encode($log->metadata, JSON_UNESCAPED_UNICODE) : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 text-center text-sm text-neutral-500">Belum ada catatan audit.</td>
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
