<?php

use App\Domain\Loyalty\Enums\AccumulationMode;
use App\Domain\Loyalty\Enums\ExpiryMode;
use App\Domain\Loyalty\Enums\ProgramStatus;
use App\Domain\Loyalty\Enums\RoundingMode;
use App\Domain\Loyalty\Enums\RuleType;
use App\Domain\Loyalty\Enums\StackingMode;
use App\Domain\Loyalty\LoyaltyProgramService;
use App\Domain\Loyalty\StampRuleEvaluator;
use App\Domain\Loyalty\Stamps\StampContext;
use App\Domain\Loyalty\Stamps\StampEvaluation;
use App\Domain\Loyalty\Stamps\StampItem;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Models\Business;
use App\Models\LoyaltyProgram;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Business $business;
    public LoyaltyProgram $program;
    public bool $canManage = false;

    public string $name = '';
    public string $description = '';
    public string $timezone = '';
    public string $accumulation_mode = '';
    public string $expiry_mode = '';
    public ?int $expiry_days = null;
    public string $expiry_at = '';
    public string $stacking_mode = '';
    public int $priority = 100;
    public ?string $minimum_transaction_amount = null;
    public ?int $max_stamps_per_transaction = null;
    public string $starts_at = '';
    public string $ends_at = '';

    public bool $show_rule_form = false;
    public ?int $editing_rule_id = null;
    public string $rule_name = '';
    public string $rule_type = RuleType::PerTransaction->value;
    public int $rule_priority = 100;
    public bool $rule_is_active = true;
    public ?string $rule_minimum_amount = null;
    public ?string $rule_amount_step = null;
    public ?int $rule_stamps_per_step = null;
    public ?int $rule_stamps_per_transaction = 1;
    public ?int $rule_max_stamps = null;
    public string $rule_rounding = RoundingMode::Floor->value;
    public string $rule_valid_from = '';
    public string $rule_valid_until = '';
    public array $rule_items = [];

    public string $preview_amount = '100000';
    public string $preview_item_code = '';
    public int $preview_item_quantity = 1;

    public function mount(Business $business, LoyaltyProgram $program, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless((int) $program->business_id === (int) $business->getKey(), 404);
        abort_unless($context->can(Permission::LoyaltyView), 403);

        $this->business = $business;
        $this->program = $program;
        $this->canManage = $context->can(Permission::LoyaltyManage);

        $this->fillProgramForm();
    }

    #[Computed]
    public function rules()
    {
        return $this->program->rules()->get();
    }

    #[Computed]
    public function versions()
    {
        return $this->program->versions()->limit(6)->get();
    }

    #[Computed]
    public function preview(): StampEvaluation
    {
        $items = [];

        if (trim($this->preview_item_code) !== '') {
            $items[] = new StampItem(
                $this->preview_item_code,
                $this->preview_item_code,
                (string) max(1, $this->preview_item_quantity),
            );
        }

        return app(StampRuleEvaluator::class)->evaluate(
            $this->program,
            $this->program->rulesInEvaluationOrder(),
            new StampContext(
                $this->preview_amount === '' ? '0' : $this->preview_amount,
                $items,
            ),
        );
    }

    public function updatedPreviewAmount(): void
    {
        unset($this->preview);
    }

    public function updatedPreviewItemCode(): void
    {
        unset($this->preview);
    }

    public function updatedPreviewItemQuantity(): void
    {
        unset($this->preview);
    }

    public function saveProgram(LoyaltyProgramService $programs): void
    {
        abort_unless($this->canManage, 403);

        try {
            $this->program = $programs->update($this->business, $this->program, [
                'name' => $this->name,
                'description' => $this->description === '' ? null : $this->description,
                'timezone' => $this->timezone,
                'accumulation_mode' => $this->accumulation_mode,
                'expiry_mode' => $this->expiry_mode,
                'expiry_days' => $this->expiry_days,
                'expiry_at' => $this->expiry_at === '' ? null : $this->expiry_at,
                'stacking_mode' => $this->stacking_mode,
                'priority' => $this->priority,
                'minimum_transaction_amount' => $this->minimum_transaction_amount === '' ? null : $this->minimum_transaction_amount,
                'max_stamps_per_transaction' => $this->max_stamps_per_transaction,
                'starts_at' => $this->starts_at === '' ? null : $this->starts_at,
                'ends_at' => $this->ends_at === '' ? null : $this->ends_at,
            ], Auth::user());
        } catch (ValidationException $exception) {
            $this->mapErrors($exception);

            return;
        }

        $this->fillProgramForm();
        unset($this->preview, $this->versions);

        session()->flash('status', 'Pengaturan program disimpan.');
    }

    public function changeStatus(string $status, LoyaltyProgramService $programs): void
    {
        abort_unless($this->canManage, 403);

        try {
            $this->program = $programs->changeStatus(
                $this->business,
                $this->program,
                ProgramStatus::from($status),
                Auth::user(),
            );
        } catch (ValidationException $exception) {
            $this->mapErrors($exception);

            return;
        }

        unset($this->preview, $this->versions);

        session()->flash('status', 'Status program diubah menjadi '.$this->program->status->label().'.');
    }

    public function newRule(): void
    {
        abort_unless($this->canManage, 403);

        $this->resetRuleForm();
        $this->show_rule_form = true;
    }

    public function editRule(int $ruleId): void
    {
        abort_unless($this->canManage, 403);

        $rule = $this->program->rules()->whereKey($ruleId)->firstOrFail();

        $this->editing_rule_id = $rule->getKey();
        $this->rule_name = $rule->name;
        $this->rule_type = $rule->rule_type->value;
        $this->rule_priority = (int) $rule->priority;
        $this->rule_is_active = (bool) $rule->is_active;
        $this->rule_minimum_amount = $rule->minimum_amount;
        $this->rule_amount_step = $rule->amount_step;
        $this->rule_stamps_per_step = $rule->stamps_per_step;
        $this->rule_stamps_per_transaction = $rule->stamps_per_transaction;
        $this->rule_max_stamps = $rule->max_stamps_per_transaction;
        $this->rule_rounding = $rule->rounding->value;
        $this->rule_valid_from = $this->toLocalInput($rule->valid_from);
        $this->rule_valid_until = $this->toLocalInput($rule->valid_until);
        $this->rule_items = array_values($rule->item_rule_json['items'] ?? []);
        $this->show_rule_form = true;
        $this->resetValidation();
    }

    public function saveRule(LoyaltyProgramService $programs): void
    {
        abort_unless($this->canManage, 403);

        $data = [
            'name' => $this->rule_name,
            'rule_type' => $this->rule_type,
            'priority' => $this->rule_priority,
            'is_active' => $this->rule_is_active,
            'minimum_amount' => $this->rule_minimum_amount === '' ? null : $this->rule_minimum_amount,
            'amount_step' => $this->rule_amount_step === '' ? null : $this->rule_amount_step,
            'stamps_per_step' => $this->rule_stamps_per_step,
            'stamps_per_transaction' => $this->rule_stamps_per_transaction,
            'max_stamps_per_transaction' => $this->rule_max_stamps,
            'rounding' => $this->rule_rounding,
            'valid_from' => $this->rule_valid_from === '' ? null : $this->rule_valid_from,
            'valid_until' => $this->rule_valid_until === '' ? null : $this->rule_valid_until,
            'items' => $this->rule_items,
        ];

        try {
            if ($this->editing_rule_id !== null) {
                $rule = $this->program->rules()->whereKey($this->editing_rule_id)->firstOrFail();
                $programs->updateRule($this->business, $this->program, $rule, $data, Auth::user());
            } else {
                $programs->addRule($this->business, $this->program, $data, Auth::user());
            }
        } catch (ValidationException $exception) {
            $this->mapRuleErrors($exception);

            return;
        }

        $this->program->refresh();
        $this->show_rule_form = false;
        $this->resetRuleForm();
        unset($this->rules, $this->preview, $this->versions);

        session()->flash('status', 'Aturan stamp disimpan.');
    }

    public function deleteRule(int $ruleId, LoyaltyProgramService $programs): void
    {
        abort_unless($this->canManage, 403);

        $rule = $this->program->rules()->whereKey($ruleId)->firstOrFail();

        try {
            $programs->deleteRule($this->business, $this->program, $rule, Auth::user());
        } catch (ValidationException $exception) {
            $this->mapErrors($exception);

            return;
        }

        $this->program->refresh();
        unset($this->rules, $this->preview, $this->versions);

        session()->flash('status', 'Aturan stamp dihapus.');
    }

    public function addRuleItem(): void
    {
        $this->rule_items[] = ['code' => '', 'name' => '', 'stamps' => 1, 'basis' => 'line'];
    }

    public function removeRuleItem(int $index): void
    {
        unset($this->rule_items[$index]);
        $this->rule_items = array_values($this->rule_items);
    }

    private function fillProgramForm(): void
    {
        $this->name = $this->program->name;
        $this->description = $this->program->description ?? '';
        $this->timezone = $this->program->timezone;
        $this->accumulation_mode = $this->program->accumulation_mode->value;
        $this->expiry_mode = $this->program->expiry_mode->value;
        $this->expiry_days = $this->program->expiry_days;
        $this->expiry_at = $this->toLocalInput($this->program->expiry_at);
        $this->stacking_mode = $this->program->stacking_mode->value;
        $this->priority = (int) $this->program->priority;
        $this->minimum_transaction_amount = $this->program->minimum_transaction_amount;
        $this->max_stamps_per_transaction = $this->program->max_stamps_per_transaction;
        $this->starts_at = $this->toLocalInput($this->program->starts_at);
        $this->ends_at = $this->toLocalInput($this->program->ends_at);
    }

    private function resetRuleForm(): void
    {
        $this->editing_rule_id = null;
        $this->rule_name = '';
        $this->rule_type = RuleType::PerTransaction->value;
        $this->rule_priority = 100;
        $this->rule_is_active = true;
        $this->rule_minimum_amount = null;
        $this->rule_amount_step = null;
        $this->rule_stamps_per_step = null;
        $this->rule_stamps_per_transaction = 1;
        $this->rule_max_stamps = null;
        $this->rule_rounding = RoundingMode::Floor->value;
        $this->rule_valid_from = '';
        $this->rule_valid_until = '';
        $this->rule_items = [];
        $this->resetValidation();
    }

    private function toLocalInput($value): string
    {
        if ($value === null) {
            return '';
        }

        return $value->copy()->setTimezone($this->program->timezone)->format('Y-m-d\TH:i');
    }

    private function mapErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $this->addError($field, $message);
            }
        }
    }

    private function mapRuleErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            $target = $field === 'items' || str_starts_with($field, 'items.')
                ? $field
                : 'rule_'.$field;

            foreach ($messages as $message) {
                $this->addError($target, $message);
            }
        }
    }
}; ?>

@php
    $statusStyles = [
        'active' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
        'paused' => 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
        'ended' => 'bg-neutral-200 text-neutral-600 dark:bg-neutral-700 dark:text-neutral-300',
        'draft' => 'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
    ];
    $previewReasons = [
        'program_inactive' => 'Program belum aktif, jadi belum memberi stamp.',
        'outside_program_period' => 'Tanggal transaksi di luar periode program.',
        'below_minimum_transaction' => 'Nominal transaksi di bawah minimum program.',
    ];
@endphp

<div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $business->name }}
            </p>
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <flux:heading size="xl">{{ $program->name }}</flux:heading>
                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide {{ $statusStyles[$program->status->value] ?? '' }}">
                    {{ $program->status->label() }}
                </span>
            </div>
            <flux:subheading>Versi {{ $program->current_version }} · {{ $program->timezone }}</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('business.loyalty.index', $business)" wire:navigate icon="arrow-left">
                Semua program
            </flux:button>
            <flux:button :href="route('business.dashboard', $business)" wire:navigate>
                Dashboard
            </flux:button>
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @error('status')
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">
            {{ $message }}
        </div>
    @enderror

    @error('program')
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">
            {{ $message }}
        </div>
    @enderror

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
        <div class="space-y-6">
            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold">Pengaturan program</h2>
                        <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                            Perubahan saat program tidak lagi draf membuat versi konfigurasi baru.
                        </p>
                    </div>
                    @if ($program->isEnded())
                        <span class="text-xs font-medium text-neutral-500 dark:text-neutral-400">Terkunci — program berakhir</span>
                    @endif
                </div>

                @if ($canManage && ! $program->isEnded())
                    <form wire:submit="saveProgram" class="mt-5 space-y-4">
                        <flux:input wire:model="name" label="Nama program" required />
                        @error('name')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror

                        <flux:textarea wire:model="description" label="Deskripsi" rows="2" />

                        <div class="grid gap-4 sm:grid-cols-2">
                            <flux:select wire:model="accumulation_mode" label="Mode akumulasi">
                                @foreach (AccumulationMode::cases() as $mode)
                                    <flux:select.option value="{{ $mode->value }}">{{ $mode->label() }}</flux:select.option>
                                @endforeach
                            </flux:select>

                            <flux:select wire:model="stacking_mode" label="Penggabungan aturan">
                                @foreach (StackingMode::cases() as $mode)
                                    <flux:select.option value="{{ $mode->value }}">{{ $mode->label() }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <flux:select wire:model="timezone" label="Zona waktu">
                                <flux:select.option value="Asia/Jakarta">Asia/Jakarta (WIB)</flux:select.option>
                                <flux:select.option value="Asia/Makassar">Asia/Makassar (WITA)</flux:select.option>
                                <flux:select.option value="Asia/Jayapura">Asia/Jayapura (WIT)</flux:select.option>
                                <flux:select.option value="UTC">UTC</flux:select.option>
                            </flux:select>

                            <flux:input wire:model="priority" type="number" min="1" label="Prioritas program" />
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <flux:input wire:model="starts_at" type="datetime-local" label="Mulai (opsional)" />
                            <flux:input wire:model="ends_at" type="datetime-local" label="Selesai (opsional)" />
                        </div>
                        @error('starts_at')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                        @error('ends_at')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror

                        <div class="grid gap-4 sm:grid-cols-2">
                            <flux:select wire:model="expiry_mode" label="Masa berlaku stamp">
                                @foreach (ExpiryMode::cases() as $mode)
                                    <flux:select.option value="{{ $mode->value }}">{{ $mode->label() }}</flux:select.option>
                                @endforeach
                            </flux:select>

                            @if ($expiry_mode === ExpiryMode::DaysAfterEarned->value)
                                <flux:input wire:model="expiry_days" type="number" min="1" label="Hari setelah stamp diperoleh" />
                            @elseif ($expiry_mode === ExpiryMode::FixedDate->value)
                                <flux:input wire:model="expiry_at" type="datetime-local" label="Tanggal kedaluwarsa" />
                            @endif
                        </div>
                        @error('expiry_days')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                        @error('expiry_at')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror

                        <div class="grid gap-4 sm:grid-cols-2">
                            <flux:input wire:model="minimum_transaction_amount" type="number" min="0" step="0.01" label="Minimum nominal transaksi (opsional)" />
                            <flux:input wire:model="max_stamps_per_transaction" type="number" min="1" label="Maksimum stamp per transaksi (opsional)" />
                        </div>

                        @error('accumulation_mode')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                        @error('stacking_mode')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                        @error('timezone')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                        @error('minimum_transaction_amount')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                        @error('max_stamps_per_transaction')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror

                        <div class="flex flex-wrap items-center gap-3">
                            <flux:button type="submit" variant="primary" icon="check" wire:loading.attr="disabled">
                                Simpan pengaturan
                            </flux:button>
                            <span class="text-xs text-neutral-500 dark:text-neutral-400">
                                {{ $accumulation_mode === AccumulationMode::ResetOnReward->value ? 'Stamp direset setelah reward ditukar.' : 'Stamp dipotong sesuai biaya reward.' }}
                            </span>
                        </div>
                    </form>
                @else
                    <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Mode akumulasi</dt>
                            <dd class="mt-1 font-medium">{{ $program->accumulation_mode->label() }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Penggabungan</dt>
                            <dd class="mt-1 font-medium">{{ $program->stacking_mode->label() }} · prioritas {{ $program->priority }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Periode</dt>
                            <dd class="mt-1 font-medium">
                                {{ $program->starts_at?->format('d M Y H:i') ?? 'Kapan saja' }}
                                –
                                {{ $program->ends_at?->format('d M Y H:i') ?? 'Tanpa batas' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Kedaluwarsa stamp</dt>
                            <dd class="mt-1 font-medium">{{ $program->expiry_mode->label() }}</dd>
                        </div>
                    </dl>
                @endif
            </section>

            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold">Aturan stamp</h2>
                        <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                            Perhitungan selalu dilakukan di server berdasarkan aturan yang aktif.
                        </p>
                    </div>
                    @if ($canManage && ! $program->isEnded())
                        <flux:button size="sm" variant="primary" icon="plus" wire:click="newRule">Tambah aturan</flux:button>
                    @endif
                </div>

                <div class="mt-4 divide-y divide-neutral-200 dark:divide-neutral-700">
                    @forelse ($this->rules as $rule)
                        <div class="flex flex-wrap items-start justify-between gap-3 py-4">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-sm font-medium">{{ $rule->name }}</p>
                                    <span class="rounded-full bg-neutral-100 px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-neutral-600 dark:bg-neutral-800 dark:text-neutral-300">
                                        {{ $rule->rule_type->label() }}
                                    </span>
                                    @unless ($rule->is_active)
                                        <span class="rounded-full bg-neutral-200 px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-neutral-600 dark:bg-neutral-700 dark:text-neutral-300">
                                            Nonaktif
                                        </span>
                                    @endunless
                                </div>
                                <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">
                                    Prioritas {{ $rule->priority }}
                                    @if ($rule->rule_type === RuleType::PerTransaction)
                                        · {{ $rule->stamps_per_transaction }} stamp per transaksi
                                    @elseif ($rule->rule_type === RuleType::AmountThreshold)
                                        · setiap {{ number_format((float) $rule->amount_step, 0, ',', '.') }} mendapat {{ $rule->stamps_per_step }} stamp ({{ $rule->rounding->label() }})
                                    @else
                                        · {{ count($rule->item_rule_json['items'] ?? []) }} produk/layanan
                                    @endif
                                    @if ($rule->minimum_amount !== null)
                                        · min {{ number_format((float) $rule->minimum_amount, 0, ',', '.') }}
                                    @endif
                                    @if ($rule->max_stamps_per_transaction !== null)
                                        · cap {{ $rule->max_stamps_per_transaction }}
                                    @endif
                                </p>
                                @if ($rule->valid_from || $rule->valid_until)
                                    <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">
                                        Berlaku {{ $rule->valid_from?->format('d M Y H:i') ?? 'sekarang' }}
                                        – {{ $rule->valid_until?->format('d M Y H:i') ?? 'tanpa batas' }}
                                    </p>
                                @endif
                            </div>

                            @if ($canManage && ! $program->isEnded())
                                <div class="flex items-center gap-2">
                                    <flux:button size="sm" wire:click="editRule({{ $rule->id }})">Ubah</flux:button>
                                    <flux:button
                                        size="sm"
                                        variant="danger"
                                        icon="trash"
                                        wire:click="deleteRule({{ $rule->id }})"
                                        wire:confirm="Hapus aturan ini?"
                                    >
                                        Hapus
                                    </flux:button>
                                </div>
                            @endif
                        </div>
                    @empty
                        <p class="py-6 text-sm text-neutral-500 dark:text-neutral-400">
                            Belum ada aturan. Program tidak dapat diaktifkan tanpa minimal satu aturan aktif.
                        </p>
                    @endforelse
                </div>
            </section>

            @if ($show_rule_form && $canManage && ! $program->isEnded())
                <section class="rounded-xl border border-sky-200 bg-sky-50/40 p-6 dark:border-sky-500/30 dark:bg-sky-500/5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-base font-semibold">
                            {{ $editing_rule_id !== null ? 'Ubah aturan' : 'Aturan baru' }}
                        </h2>
                        <flux:button size="sm" wire:click="$set('show_rule_form', false)">Tutup</flux:button>
                    </div>

                    <form wire:submit="saveRule" class="mt-4 space-y-4">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <flux:input wire:model="rule_name" label="Nama aturan" required />
                            <flux:select wire:model.live="rule_type" label="Jenis aturan">
                                @foreach (RuleType::cases() as $type)
                                    <flux:select.option value="{{ $type->value }}">{{ $type->label() }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                        @error('rule_name')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror

                        <div class="grid gap-4 sm:grid-cols-2">
                            <flux:input wire:model="rule_priority" type="number" min="1" label="Prioritas (kecil = lebih tinggi)" />
                            <flux:input wire:model="rule_minimum_amount" type="number" min="0" step="0.01" label="Minimum nominal (opsional)" />
                        </div>
                        @error('rule_priority')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror

                        @if ($rule_type === RuleType::PerTransaction->value)
                            <div class="grid gap-4 sm:grid-cols-2">
                                <flux:input wire:model="rule_stamps_per_transaction" type="number" min="1" label="Stamp per transaksi" />
                                <flux:input wire:model="rule_max_stamps" type="number" min="1" label="Maksimum stamp aturan (opsional)" />
                            </div>
                            @error('rule_stamps_per_transaction')
                                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        @elseif ($rule_type === RuleType::AmountThreshold->value)
                            <div class="grid gap-4 sm:grid-cols-3">
                                <flux:input wire:model="rule_amount_step" type="number" min="0.01" step="0.01" label="Setiap nominal" />
                                <flux:input wire:model="rule_stamps_per_step" type="number" min="1" label="Stamp per langkah" />
                                <flux:select wire:model="rule_rounding" label="Pembulatan">
                                    @foreach (RoundingMode::cases() as $rounding)
                                        <flux:select.option value="{{ $rounding->value }}">{{ $rounding->label() }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            </div>
                            @error('rule_amount_step')
                                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                            @error('rule_stamps_per_step')
                                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        @else
                            <div class="space-y-3 rounded-lg border border-neutral-200 bg-white p-4 dark:border-neutral-700 dark:bg-neutral-900">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-sm font-medium">Produk/layanan yang mendapat stamp</p>
                                    <flux:button size="sm" type="button" icon="plus" wire:click="addRuleItem">Tambah item</flux:button>
                                </div>

                                @forelse ($rule_items as $index => $item)
                                    <div class="grid gap-3 sm:grid-cols-[1fr_1fr_100px_120px_auto]" wire:key="rule-item-{{ $index }}">
                                        <flux:input wire:model="rule_items.{{ $index }}.code" label="Kode" placeholder="KOPI-SUSU" />
                                        <flux:input wire:model="rule_items.{{ $index }}.name" label="Nama" placeholder="Kopi Susu" />
                                        <flux:input wire:model="rule_items.{{ $index }}.stamps" type="number" min="1" label="Stamp" />
                                        <flux:select wire:model="rule_items.{{ $index }}.basis" label="Dasar">
                                            <flux:select.option value="line">Per baris</flux:select.option>
                                            <flux:select.option value="quantity">Per kuantitas</flux:select.option>
                                        </flux:select>
                                        <div class="flex items-end">
                                            <flux:button size="sm" type="button" variant="danger" icon="trash" wire:click="removeRuleItem({{ $index }})">
                                                Hapus
                                            </flux:button>
                                        </div>
                                    </div>
                                @empty
                                    <p class="text-sm text-neutral-500 dark:text-neutral-400">
                                        Belum ada item. Tambahkan kode atau nama produk/layanan.
                                    </p>
                                @endforelse

                                @error('items')
                                    <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        @endif

                        <div class="grid gap-4 sm:grid-cols-2">
                            <flux:input wire:model="rule_valid_from" type="datetime-local" label="Berlaku dari (opsional)" />
                            <flux:input wire:model="rule_valid_until" type="datetime-local" label="Berlaku sampai (opsional)" />
                        </div>
                        @error('rule_valid_until')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror

                        <flux:checkbox wire:model="rule_is_active" label="Aturan aktif" />

                        <flux:button type="submit" variant="primary" icon="check" wire:loading.attr="disabled">
                            {{ $editing_rule_id !== null ? 'Simpan perubahan' : 'Tambah aturan' }}
                        </flux:button>
                    </form>
                </section>
            @endif
        </div>

        <div class="space-y-6">
            @if ($canManage)
                <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                    <h2 class="text-base font-semibold">Status program</h2>
                    <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                        Program aktif memberi stamp. Program berakhir tidak dapat dibuka kembali.
                    </p>

                    <div class="mt-4 flex flex-wrap gap-2">
                        @foreach ($program->status->allowedTransitions() as $target)
                            @if ($target === ProgramStatus::Ended)
                                <flux:button
                                    size="sm"
                                    wire:click="changeStatus('{{ $target->value }}')"
                                    wire:confirm="Akhiri program? Program yang berakhir tidak dapat diaktifkan lagi."
                                >
                                    Akhiri program
                                </flux:button>
                            @else
                                <flux:button
                                    size="sm"
                                    :variant="$target === ProgramStatus::Active ? 'primary' : 'filled'"
                                    wire:click="changeStatus('{{ $target->value }}')"
                                >
                                    {{ $target === ProgramStatus::Active
                                        ? ($program->status === ProgramStatus::Paused ? 'Aktifkan kembali' : 'Aktifkan')
                                        : 'Jeda program' }}
                                </flux:button>
                            @endif
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Pratinjau kartu stamp</h2>
                <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                    Simulasi server-side. Tidak menyimpan transaksi atau stamp.
                </p>

                <div class="mt-4 space-y-3">
                    <flux:input wire:model.live.debounce.400ms="preview_amount" type="number" min="0" step="0.01" label="Nominal transaksi" />
                    <div class="grid grid-cols-[1fr_90px] gap-3">
                        <flux:input wire:model.live.debounce.400ms="preview_item_code" label="Kode item (opsional)" placeholder="KOPI" />
                        <flux:input wire:model.live.debounce.400ms="preview_item_quantity" type="number" min="1" label="Qty" />
                    </div>
                </div>

                <div class="mt-4 rounded-lg border border-dashed border-neutral-300 p-4 dark:border-neutral-600">
                    @if (! $this->preview->isApplicable())
                        <p class="text-sm text-amber-700 dark:text-amber-300">
                            {{ $previewReasons[$this->preview->reason] ?? 'Program tidak memberi stamp untuk simulasi ini.' }}
                        </p>
                    @elseif ($this->preview->stamps <= 0)
                        <p class="text-sm text-neutral-500 dark:text-neutral-400">
                            Tidak ada stamp dari aturan saat ini untuk nominal tersebut.
                        </p>
                    @else
                        <div class="flex flex-wrap items-center gap-2">
                            @for ($i = 1; $i <= min(12, $this->preview->stamps); $i++)
                                <span class="flex h-9 w-9 items-center justify-center rounded-full border border-emerald-300 bg-emerald-100 text-xs font-bold text-emerald-700 dark:border-emerald-500/40 dark:bg-emerald-500/15 dark:text-emerald-300">
                                    ★
                                </span>
                            @endfor
                            @if ($this->preview->stamps > 12)
                                <span class="text-sm font-semibold text-emerald-700 dark:text-emerald-300">+{{ $this->preview->stamps - 12 }}</span>
                            @endif
                        </div>
                        <p class="mt-3 text-sm font-semibold text-neutral-800 dark:text-neutral-100">
                            {{ $this->preview->stamps }} stamp
                            @if ($this->preview->capApplied)
                                <span class="font-normal text-neutral-500 dark:text-neutral-400">(dibatasi cap program)</span>
                            @endif
                        </p>
                    @endif

                    @if ($this->preview->breakdown !== [])
                        <ul class="mt-3 space-y-1 text-xs text-neutral-600 dark:text-neutral-300">
                            @foreach ($this->preview->breakdown as $result)
                                <li class="flex items-center justify-between gap-2">
                                    <span class="{{ $result->awarded ? 'font-medium' : 'line-through opacity-60' }}">
                                        {{ $result->ruleName }}
                                    </span>
                                    <span>{{ $result->awarded ? $result->stamps.' stamp' : 'tidak dipakai' }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>

            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Riwayat versi</h2>
                <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                    Snapshot konfigurasi yang dipakai transaksi.
                </p>

                <ul class="mt-4 space-y-2 text-sm">
                    @forelse ($this->versions as $version)
                        <li class="flex items-center justify-between gap-2">
                            <span class="font-medium">Versi {{ $version->version_number }}</span>
                            <span class="text-xs text-neutral-500 dark:text-neutral-400">
                                {{ $version->created_at?->format('d M Y H:i') ?? '—' }}
                            </span>
                        </li>
                    @empty
                        <li class="text-neutral-500 dark:text-neutral-400">Belum ada versi.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</div>
