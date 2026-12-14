<?php

use App\Domain\Reporting\MemberImportService;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Models\Business;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('components.layouts.app')] class extends Component {
    use WithFileUploads;

    public Business $business;
    public $csvFile = null;
    public ?string $rawCsvContent = null;
    public ?array $preview = null;
    public ?array $result = null;

    public function mount(Business $business, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless($context->can(Permission::MembershipManage), 403);

        $this->business = $business;
    }

    public function runPreview(MemberImportService $importer): void
    {
        $this->validate([
            'csvFile' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $content = (string) file_get_contents($this->csvFile->getRealPath());
        $this->rawCsvContent = $content;
        $this->result = null;

        try {
            $this->preview = $importer->preview($this->business, Auth::user(), $content);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->preview = null;
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->addError('csvFile', $message);
                }
            }
        }
    }

    public function executeImport(MemberImportService $importer): void
    {
        if ($this->rawCsvContent === null) {
            $this->addError('csvFile', 'Silakan preview file CSV terlebih dahulu.');

            return;
        }

        $this->result = $importer->execute($this->business, Auth::user(), $this->rawCsvContent);
        $this->preview = null;
        $this->rawCsvContent = null;
        $this->reset('csvFile');

        session()->flash(
            'status',
            sprintf(
                'Import selesai: %d berhasil, %d duplikat dilewati, %d error.',
                $this->result['imported_count'],
                $this->result['duplicate_count'],
                $this->result['error_count'],
            ),
        );
    }
}; ?>

<div class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $business->name }}
            </p>
            <flux:heading size="xl" class="mt-1">Import Member CSV</flux:heading>
            <flux:subheading>Unggah file CSV berisi kolom <code class="font-mono">email</code>, <code class="font-mono">phone</code>, atau <code class="font-mono">identifier</code> untuk pratinjau dry-run sebelum disimpan.</flux:subheading>
        </div>

        <flux:button :href="route('business.members', $business)" wire:navigate icon="arrow-left">
            Kembali ke Members
        </flux:button>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <form wire:submit="runPreview" class="flex flex-wrap items-end gap-4">
            <div class="min-w-[260px] flex-1">
                <label class="mb-1 block text-xs font-medium text-neutral-700 dark:text-neutral-300">File CSV (maks 2 MB, 1.000 baris)</label>
                <input type="file" wire:model="csvFile" accept=".csv,text/csv,text/plain" class="block w-full text-sm text-neutral-600 file:mr-4 file:rounded-lg file:border-0 file:bg-neutral-900 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-white dark:text-neutral-300 dark:file:bg-white dark:file:text-neutral-900" />
                @error('csvFile')
                    <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <flux:button type="submit" variant="primary" icon="magnifying-glass">
                Preview (Dry-Run)
            </flux:button>
        </form>
    </section>

    @if ($preview !== null)
        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold">Hasil Preview</h2>
                    <p class="text-xs text-neutral-500 dark:text-neutral-400">
                        Total: {{ $preview['total_rows'] }} · Siap import: {{ $preview['valid_count'] }} · Duplikat: {{ $preview['duplicate_count'] }} · Error: {{ $preview['error_count'] }}
                    </p>
                </div>

                @if ($preview['valid_count'] > 0)
                    <flux:button wire:click="executeImport" variant="primary" icon="check">
                        Jalankan Import ({{ $preview['valid_count'] }} member)
                    </flux:button>
                @endif
            </div>

            <div class="mt-4 max-h-96 overflow-y-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-neutral-200 text-xs uppercase text-neutral-500 dark:border-neutral-700">
                        <tr>
                            <th class="py-2 pr-4">Baris</th>
                            <th class="py-2 pr-4">Identifier</th>
                            <th class="py-2 pr-4">Status</th>
                            <th class="py-2">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                        @foreach ($preview['rows'] as $row)
                            <tr>
                                <td class="py-2 pr-4 font-mono text-xs">{{ $row['row_number'] }}</td>
                                <td class="py-2 pr-4 font-mono text-xs">{{ $row['identifier'] }}</td>
                                <td class="py-2 pr-4">
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase {{ $row['status'] === 'valid' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' : ($row['status'] === 'duplicate' ? 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300' : 'bg-rose-100 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300') }}">
                                        {{ $row['status'] }}
                                    </span>
                                </td>
                                <td class="py-2 text-xs text-neutral-600 dark:text-neutral-300">{{ $row['message'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if ($result !== null && $result['error_rows'] !== [])
        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <h2 class="text-base font-semibold">Laporan Baris Dilewati / Error</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-neutral-200 text-xs uppercase text-neutral-500 dark:border-neutral-700">
                        <tr>
                            <th class="py-2 pr-4">Baris</th>
                            <th class="py-2 pr-4">Identifier</th>
                            <th class="py-2 pr-4">Status</th>
                            <th class="py-2">Alasan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                        @foreach ($result['error_rows'] as $row)
                            <tr>
                                <td class="py-2 pr-4 font-mono text-xs">{{ $row['row_number'] }}</td>
                                <td class="py-2 pr-4 font-mono text-xs">{{ $row['identifier'] }}</td>
                                <td class="py-2 pr-4 text-xs uppercase">{{ $row['status'] }}</td>
                                <td class="py-2 text-xs text-neutral-600 dark:text-neutral-300">{{ $row['message'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
