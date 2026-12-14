<?php

use App\Domain\Loyalty\Enums\AccumulationMode;
use App\Domain\Loyalty\Enums\StackingMode;
use App\Domain\Loyalty\LoyaltyProgramService;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Models\Business;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Business $business;
    public bool $canManage = false;

    public string $name = '';
    public string $description = '';
    public string $accumulation_mode = AccumulationMode::DeductCost->value;
    public string $stacking_mode = StackingMode::HighestOnly->value;
    public int $priority = 100;
    public string $starts_at = '';
    public string $ends_at = '';

    public function mount(Business $business, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless($context->can(Permission::LoyaltyView), 403);

        $this->business = $business;
        $this->canManage = $context->can(Permission::LoyaltyManage);
    }

    #[Computed]
    public function programs()
    {
        return $this->business->loyaltyPrograms()
            ->withCount('rules')
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'draft' THEN 1 WHEN 'paused' THEN 2 ELSE 3 END")
            ->orderByDesc('created_at')
            ->get();
    }

    public function createProgram(LoyaltyProgramService $programs): void
    {
        abort_unless($this->canManage, 403);

        try {
            $program = $programs->create($this->business, [
                'name' => $this->name,
                'description' => $this->description === '' ? null : $this->description,
                'accumulation_mode' => $this->accumulation_mode,
                'stacking_mode' => $this->stacking_mode,
                'priority' => $this->priority,
                'starts_at' => $this->starts_at === '' ? null : $this->starts_at,
                'ends_at' => $this->ends_at === '' ? null : $this->ends_at,
            ], Auth::user());
        } catch (ValidationException $exception) {
            $this->mapValidationErrors($exception);

            return;
        }

        session()->flash('status', 'Program "'.$program->name.'" dibuat sebagai draf.');

        $this->redirectRoute('business.loyalty.show', [$this->business, $program], navigate: true);
    }

    public function deleteProgram(int $programId, LoyaltyProgramService $programs): void
    {
        abort_unless($this->canManage, 403);

        $program = $this->business->loyaltyPrograms()->whereKey($programId)->firstOrFail();

        try {
            $programs->delete($this->business, $program, Auth::user());
        } catch (ValidationException $exception) {
            $this->mapValidationErrors($exception);

            return;
        }

        unset($this->programs);

        session()->flash('status', 'Draf program dihapus.');
    }

    private function mapValidationErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $this->addError($field, $message);
            }
        }
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $business->name }}
            </p>
            <flux:heading size="xl" class="mt-1">Program loyalitas</flux:heading>
            <flux:subheading>Atur program stamp yang berlaku untuk member usaha ini.</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('business.members', $business)" wire:navigate icon="identification">
                Members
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

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_380px]">
        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-base font-semibold">Daftar program</h2>
                <span class="text-xs text-neutral-500 dark:text-neutral-400">{{ $this->programs->count() }} program</span>
            </div>

            <div class="mt-4 divide-y divide-neutral-200 dark:divide-neutral-700">
                @forelse ($this->programs as $program)
                    <div class="flex flex-wrap items-start justify-between gap-3 py-4">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('business.loyalty.show', [$business, $program]) }}" wire:navigate class="text-sm font-medium hover:underline">
                                    {{ $program->name }}
                                </a>
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide {{ match ($program->status->value) {
                                    'active' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
                                    'paused' => 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
                                    'ended' => 'bg-neutral-200 text-neutral-600 dark:bg-neutral-700 dark:text-neutral-300',
                                    default => 'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
                                } }}">
                                    {{ $program->status->label() }}
                                </span>
                            </div>
                            <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">
                                {{ $program->accumulation_mode->label() }} · {{ $program->stacking_mode->label() }} · prioritas {{ $program->priority }}
                            </p>
                            <p class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">
                                {{ $program->rules_count }} aturan · versi {{ $program->current_version }}
                                @if ($program->starts_at || $program->ends_at)
                                    · {{ $program->starts_at?->format('d M Y') ?? 'kapan saja' }} – {{ $program->ends_at?->format('d M Y') ?? 'tanpa batas' }}
                                @endif
                            </p>
                        </div>

                        <div class="flex items-center gap-2">
                            <flux:button size="sm" :href="route('business.loyalty.show', [$business, $program])" wire:navigate>
                                Kelola
                            </flux:button>

                            @if ($canManage && $program->isDraft())
                                <flux:button
                                    size="sm"
                                    variant="danger"
                                    icon="trash"
                                    wire:click="deleteProgram({{ $program->id }})"
                                    wire:confirm="Hapus draf program ini? Tindakan ini tidak dapat dibatalkan."
                                >
                                    Hapus
                                </flux:button>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="py-6 text-sm text-neutral-500 dark:text-neutral-400">
                        Belum ada program loyalitas. Buat program pertama untuk mulai memberi stamp.
                    </p>
                @endforelse
            </div>
        </section>

        @if ($canManage)
            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Program baru</h2>
                <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                    Program dibuat sebagai draf. Tambahkan aturan stamp lalu aktifkan.
                </p>

                <form wire:submit="createProgram" class="mt-4 space-y-4">
                    <flux:input wire:model="name" label="Nama program" required placeholder="Stamp Kopi Nusantara" />
                    @error('name')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror

                    <flux:textarea wire:model="description" label="Deskripsi" rows="2" />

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

                    <flux:input wire:model="priority" type="number" min="1" label="Prioritas program" />

                    <div class="grid gap-3 sm:grid-cols-2">
                        <flux:input wire:model="starts_at" type="datetime-local" label="Mulai (opsional)" />
                        <flux:input wire:model="ends_at" type="datetime-local" label="Selesai (opsional)" />
                    </div>

                    @error('starts_at')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                    @error('ends_at')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                    @error('accumulation_mode')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                    @error('stacking_mode')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                    @error('business')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror

                    <flux:button type="submit" variant="primary" icon="plus" class="w-full" wire:loading.attr="disabled">
                        Buat draf program
                    </flux:button>
                </form>
            </section>
        @endif
    </div>
</div>
