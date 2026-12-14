<?php

use App\Domain\Loyalty\WalletReconciliationService;
use App\Domain\Reporting\Enums\ReportExportType;
use App\Domain\Reporting\ReportExportService;
use App\Domain\Reporting\ReportFilters;
use App\Domain\Reporting\ReportingService;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Models\Business;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\ReportExport;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    public Business $business;
    public bool $canExport = false;

    public string $dateFrom = '';
    public string $dateTo = '';
    public string $programId = '';
    public string $rewardId = '';
    public string $staffUserId = '';
    public string $status = '';
    public string $exportType = 'transactions';

    public function mount(Business $business, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless($context->can(Permission::ReportView), 403);

        $this->business = $business;
        $this->canExport = $context->can(Permission::ReportExport);

        $tz = $business->timezone ?: 'Asia/Jakarta';
        $today = now($tz);
        $this->dateFrom = $today->copy()->subDays(29)->format('Y-m-d');
        $this->dateTo = $today->format('Y-m-d');
    }

    public function updated($property): void
    {
        if (in_array($property, ['dateFrom', 'dateTo', 'programId', 'rewardId', 'staffUserId', 'status'], true)) {
            unset($this->summary, $this->rewardStockReport);
        }
    }

    #[Computed]
    public function filters(): ReportFilters
    {
        return ReportFilters::fromArray([
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'program_id' => $this->programId,
            'reward_id' => $this->rewardId,
            'staff_user_id' => $this->staffUserId,
            'status' => $this->status,
        ]);
    }

    #[Computed]
    public function summary(): array
    {
        return app(ReportingService::class)->summary($this->business, $this->filters);
    }

    #[Computed]
    public function rewardStockReport()
    {
        return app(ReportingService::class)->rewardAndStockReport($this->business, $this->filters);
    }

    #[Computed]
    public function reconciliationMismatches(): array
    {
        return app(WalletReconciliationService::class)->inspectForBusiness($this->business);
    }

    #[Computed]
    public function programs()
    {
        return LoyaltyProgram::query()
            ->where('business_id', $this->business->getKey())
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    #[Computed]
    public function rewards()
    {
        return LoyaltyReward::query()
            ->where('business_id', $this->business->getKey())
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    #[Computed]
    public function staffMembers()
    {
        return $this->business->businessUsers()->with('user:id,name')->get()->pluck('user')->filter()->unique('id')->values();
    }

    #[Computed]
    public function exports()
    {
        return ReportExport::query()
            ->with('requester:id,name')
            ->where('business_id', $this->business->getKey())
            ->latest('id')
            ->paginate(10);
    }

    public function requestExport(ReportExportService $exportService): void
    {
        abort_unless($this->canExport, 403);

        $type = ReportExportType::from($this->exportType);
        $export = $exportService->requestExport($this->business, Auth::user(), $type, $this->filters);

        unset($this->exports);

        session()->flash('status', 'Export '.$export->report_type->label().' dibuat (status: '.$export->status->label().').');
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $business->name }}
            </p>
            <flux:heading size="xl" class="mt-1">Laporan & Analitik</flux:heading>
            <flux:subheading>Ringkasan operasional, stok reward, rekonsiliasi ledger, dan export CSV.</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($business->isActive())
                <flux:button :href="route('business.audit.index', $business)" wire:navigate icon="shield-check">
                    Audit Log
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

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Filter Laporan ({{ $business->timezone }})</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-6">
            <flux:input type="date" wire:model.live="dateFrom" label="Dari tanggal" />
            <flux:input type="date" wire:model.live="dateTo" label="Sampai tanggal" />

            <div>
                <label class="mb-1 block text-xs font-medium text-neutral-700 dark:text-neutral-300">Program</label>
                <select wire:model.live="programId" class="w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm dark:border-neutral-700 dark:bg-neutral-800">
                    <option value="">Semua program</option>
                    @foreach ($this->programs as $program)
                        <option value="{{ $program->id }}">{{ $program->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-neutral-700 dark:text-neutral-300">Reward</label>
                <select wire:model.live="rewardId" class="w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm dark:border-neutral-700 dark:bg-neutral-800">
                    <option value="">Semua reward</option>
                    @foreach ($this->rewards as $reward)
                        <option value="{{ $reward->id }}">{{ $reward->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-neutral-700 dark:text-neutral-300">Staff</label>
                <select wire:model.live="staffUserId" class="w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm dark:border-neutral-700 dark:bg-neutral-800">
                    <option value="">Semua staff</option>
                    @foreach ($this->staffMembers as $staff)
                        <option value="{{ $staff->id }}">{{ $staff->name }}</option>
                    @endforeach
                </select>
            </div>

            <flux:input wire:model.live.debounce.300ms="status" label="Status" placeholder="completed / active..." />
        </div>
    </section>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
            <p class="text-xs text-neutral-500 dark:text-neutral-400">Member aktif / baru</p>
            <p class="mt-1 text-2xl font-semibold">{{ $this->summary['active_members'] }}</p>
            <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">Baru periode ini: +{{ $this->summary['new_members'] }}</p>
        </div>

        <div class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
            <p class="text-xs text-neutral-500 dark:text-neutral-400">Transaksi selesai</p>
            <p class="mt-1 text-2xl font-semibold">{{ $this->summary['transactions_completed'] }}</p>
            <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">
                {{ $business->currency }} {{ number_format((float) $this->summary['transactions_revenue'], 0, ',', '.') }} · Void/Refund: {{ $this->summary['transactions_voided_or_refunded'] }}
            </p>
        </div>

        <div class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
            <p class="text-xs text-neutral-500 dark:text-neutral-400">Stamp (Earned / Redeemed)</p>
            <p class="mt-1 text-2xl font-semibold">+{{ $this->summary['stamps_earned'] }} / -{{ $this->summary['stamps_redeemed'] }}</p>
            <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">
                Expired: {{ $this->summary['stamps_expired'] }} · Adj: {{ $this->summary['stamps_adjusted'] }} · Rev: {{ $this->summary['stamps_reversed'] }}
            </p>
        </div>

        <div class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
            <p class="text-xs text-neutral-500 dark:text-neutral-400">Penukaran Reward</p>
            <p class="mt-1 text-2xl font-semibold">{{ $this->summary['redemptions_total'] }}</p>
            <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">
                Confirmed: {{ $this->summary['redemptions_confirmed'] }} · Fulfilled: {{ $this->summary['redemptions_fulfilled'] }} · Batal: {{ $this->summary['redemptions_cancelled'] }}
            </p>
        </div>
    </div>

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold">Laporan Reward & Stok</h2>
                <p class="text-xs text-neutral-500 dark:text-neutral-400">Stok saat ini dan volume penukaran pada periode terpilih.</p>
            </div>
        </div>

        <div class="mt-4 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-neutral-200 text-xs uppercase text-neutral-500 dark:border-neutral-700">
                    <tr>
                        <th class="py-2 pr-4">Reward</th>
                        <th class="py-2 pr-4">Program</th>
                        <th class="py-2 pr-4">Status</th>
                        <th class="py-2 pr-4">Biaya</th>
                        <th class="py-2 pr-4">Sisa Stok</th>
                        <th class="py-2 pr-4">Confirmed</th>
                        <th class="py-2 pr-4">Fulfilled</th>
                        <th class="py-2">Batal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                    @forelse ($this->rewardStockReport as $row)
                        <tr>
                            <td class="py-3 pr-4 font-medium">{{ $row['reward_name'] }}</td>
                            <td class="py-3 pr-4 text-neutral-500">{{ $row['program_name'] }}</td>
                            <td class="py-3 pr-4">{{ $row['status'] }}</td>
                            <td class="py-3 pr-4">{{ $row['stamp_cost'] }}</td>
                            <td class="py-3 pr-4">{{ $row['remaining_stock'] !== null ? $row['remaining_stock'].' / '.$row['stock_quantity'] : 'Tak terbatas' }}</td>
                            <td class="py-3 pr-4">{{ $row['period_confirmed'] }}</td>
                            <td class="py-3 pr-4">{{ $row['period_fulfilled'] }}</td>
                            <td class="py-3">{{ $row['period_cancelled'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-6 text-center text-sm text-neutral-500">Belum ada reward pada usaha ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <h2 class="text-base font-semibold">Rekonsiliasi Wallet–Ledger</h2>
        <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">Memastikan saldo seluruh wallet usaha ini konsisten dengan penjumlahan append-only ledger.</p>

        @if ($this->reconciliationMismatches === [])
            <div class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
                Semua saldo wallet usaha ini konsisten dengan ledger (0 selisih).
            </div>
        @else
            <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                <p class="font-semibold">Ditemukan {{ count($this->reconciliationMismatches) }} wallet tidak sesuai ledger:</p>
                <ul class="mt-2 list-disc pl-5 text-xs">
                    @foreach ($this->reconciliationMismatches as $mismatch)
                        <li>Wallet #{{ $mismatch['wallet_id'] }}: tersimpan {{ $mismatch['stored'] }}, seharusnya {{ $mismatch['expected'] }} (selisih {{ $mismatch['difference'] }}).</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </section>

    @if ($canExport)
        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold">Export CSV (Queued & Minimasi PII)</h2>
                    <p class="text-xs text-neutral-500 dark:text-neutral-400">Email dan nomor HP dimasking pada hasil export member.</p>
                </div>

                <form wire:submit="requestExport" class="flex flex-wrap items-end gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-neutral-700 dark:text-neutral-300">Jenis Data</label>
                        <select wire:model="exportType" class="rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm dark:border-neutral-700 dark:bg-neutral-800">
                            @foreach (ReportExportType::cases() as $case)
                                <option value="{{ $case->value }}">{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <flux:button type="submit" variant="primary" icon="arrow-down-tray">
                        Buat Export CSV
                    </flux:button>
                </form>
            </div>

            <div class="mt-4 divide-y divide-neutral-200 dark:divide-neutral-700">
                @forelse ($this->exports as $export)
                    <div class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                        <div>
                            <p class="font-medium">{{ $export->report_type->label() }} · <span class="font-mono text-xs">{{ $export->file_name }}</span></p>
                            <p class="text-xs text-neutral-500 dark:text-neutral-400">
                                Status: {{ $export->status->label() }} · {{ $export->row_count }} baris · Oleh {{ $export->requester?->name ?? 'Sistem' }}
                            </p>
                        </div>
                        @if ($export->isDownloadable())
                            <flux:button size="sm" :href="route('business.reports.exports.download', [$business, $export])" icon="arrow-down-tray">
                                Unduh
                            </flux:button>
                        @endif
                    </div>
                @empty
                    <p class="py-4 text-sm text-neutral-500">Belum ada riwayat export.</p>
                @endforelse
            </div>

            <div class="mt-4">
                {{ $this->exports->links() }}
            </div>
        </section>
    @endif
</div>
