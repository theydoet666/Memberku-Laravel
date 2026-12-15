<?php

use App\Domain\Membership\Enums\MembershipStatus;
use App\Domain\Security\RateLimitGuard;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Domain\Transactions\Enums\TransactionItemType;
use App\Domain\Transactions\TransactionService;
use App\Models\Business;
use App\Models\Membership;
use App\Models\Transaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Business $business;
    public string $membershipId = '';
    public string $occurredAt = '';
    public string $discountAmount = '0';
    public string $taxAmount = '0';
    public string $notes = '';
    public array $items = [];
    public string $createKey = '';
    public string $completeKey = '';

    public function mount(Business $business, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless($context->can(Permission::TransactionCreate), 403);

        $this->business = $business;
        $this->occurredAt = now($business->timezone)->format('Y-m-d\TH:i');
        $this->createKey = (string) Str::uuid();
        $this->completeKey = (string) Str::uuid();
        $this->addItem();
    }

    #[Computed]
    public function memberships()
    {
        return $this->business->memberships()
            ->where('status', MembershipStatus::Active->value)
            ->with('customer')
            ->orderBy('member_number')
            ->get();
    }

    public function itemTypes(): array
    {
        return TransactionItemType::cases();
    }

    #[Computed]
    public function previewTotal(): string
    {
        $subtotal = '0.00';

        foreach ($this->items as $item) {
            $quantity = (string) ($item['quantity'] ?? '0');
            $price = (string) ($item['unit_price'] ?? '0');

            if (! is_numeric($quantity) || ! is_numeric($price)) {
                continue;
            }

            $subtotal = bcadd($subtotal, bcmul($quantity, $price, 2), 2);
        }

        $discount = is_numeric($this->discountAmount) ? $this->discountAmount : '0';
        $tax = is_numeric($this->taxAmount) ? $this->taxAmount : '0';

        return bcsub(bcadd($subtotal, (string) $tax, 2), (string) $discount, 2);
    }

    public function addItem(): void
    {
        $this->items[] = [
            'item_code' => '',
            'item_name' => '',
            'item_type' => TransactionItemType::Product->value,
            'quantity' => '1',
            'unit_price' => '0',
        ];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);

        if ($this->items === []) {
            $this->addItem();
        }
    }

    public function saveDraft(TransactionService $transactions): void
    {
        $this->persist($transactions, false);
    }

    public function saveAndComplete(TransactionService $transactions): void
    {
        $this->persist($transactions, true);
    }

    private function persist(TransactionService $transactions, bool $complete): void
    {
        app(RateLimitGuard::class)->attempt(
            'transaction-create',
            (string) Auth::id().':'.$this->business->getKey(),
            60,
            60,
            'items',
            'Terlalu banyak upaya transaksi.',
        );

        $membership = $this->business->memberships()->whereKey($this->membershipId)->first();

        if ($membership === null) {
            $this->addError('membershipId', 'Pilih member aktif terlebih dahulu.');

            return;
        }

        try {
            $transaction = $transactions->createDraft(
                $this->business,
                $membership,
                [
                    'occurred_at' => $this->occurredAt === '' ? null : $this->occurredAt,
                    'discount_amount' => $this->discountAmount === '' ? 0 : $this->discountAmount,
                    'tax_amount' => $this->taxAmount === '' ? 0 : $this->taxAmount,
                    'notes' => $this->notes === '' ? null : $this->notes,
                    'items' => $this->items,
                ],
                Auth::user(),
                $this->createKey,
            );

            if ($complete) {
                $transaction = $transactions->complete(
                    $this->business,
                    $transaction,
                    Auth::user(),
                    $this->completeKey,
                );
            }
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $key = str_starts_with($field, 'items.')
                    ? preg_replace('/^items\.(\d+)\./', 'items.$1.', $field)
                    : $field;

                foreach ($messages as $message) {
                    $this->addError($key ?? $field, $message);
                }
            }

            return;
        }

        session()->flash('status', $complete ? 'Transaksi disimpan dan stamp dihitung.' : 'Draf transaksi disimpan.');

        $this->redirectRoute('business.transactions.show', [$this->business, $transaction], navigate: true);
    }
}; ?>

<div class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $business->name }}
            </p>
            <flux:heading size="xl" class="mt-1">Transaksi baru</flux:heading>
            <flux:subheading>Stamp dihitung server-side setelah transaksi diselesaikan.</flux:subheading>
        </div>

        <flux:button :href="route('business.transactions.index', $business)" wire:navigate icon="arrow-left">
            Kembali
        </flux:button>
    </div>

    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
            {{ $errors->first() }}
        </div>
    @endif

    <form wire:submit="saveDraft" class="space-y-6">
        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <h2 class="text-base font-semibold">Informasi transaksi</h2>

            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <flux:select wire:model="membershipId" label="Member" searchable>
                    <flux:select.option value="">Pilih member aktif</flux:select.option>
                    @foreach ($this->memberships as $membership)
                        <flux:select.option value="{{ $membership->getKey() }}">
                            {{ $membership->member_number }} — {{ $membership->customer->name }}
                        </flux:select.option>
                    @endforeach
                </flux:select>

                <flux:input wire:model="occurredAt" type="datetime-local" label="Waktu transaksi" />

                <flux:input wire:model.live="discountAmount" type="number" step="0.01" min="0" label="Diskon ({{ $business->currency }})" />
                <flux:input wire:model.live="taxAmount" type="number" step="0.01" min="0" label="Pajak ({{ $business->currency }})" />
            </div>

            <flux:textarea wire:model="notes" label="Catatan" rows="2" class="mt-4" />
        </section>

        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold">Item transaksi</h2>
                    <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">Item dipakai untuk aturan stamp berbasis produk.</p>
                </div>

                <flux:button type="button" wire:click="addItem" icon="plus" size="sm">Tambah item</flux:button>
            </div>

            <div class="mt-4 space-y-4">
                @foreach ($items as $index => $item)
                    <div class="rounded-lg border border-neutral-200 p-4 dark:border-neutral-700" wire:key="item-{{ $index }}">
                        <div class="grid gap-3 md:grid-cols-12">
                            <div class="md:col-span-2">
                                <flux:input wire:model="items.{{ $index }}.item_code" label="Kode" placeholder="KOPI" />
                            </div>
                            <div class="md:col-span-4">
                                <flux:input wire:model="items.{{ $index }}.item_name" label="Nama item" required />
                            </div>
                            <div class="md:col-span-2">
                                <flux:select wire:model="items.{{ $index }}.item_type" label="Tipe">
                                    @foreach ($this->itemTypes() as $type)
                                        <flux:select.option value="{{ $type->value }}">{{ $type->label() }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            </div>
                            <div class="md:col-span-2">
                                <flux:input wire:model.live="items.{{ $index }}.quantity" type="number" step="0.001" min="0.001" label="Qty" />
                            </div>
                            <div class="md:col-span-2">
                                <flux:input wire:model.live="items.{{ $index }}.unit_price" type="number" step="0.01" min="0" label="Harga" />
                            </div>
                        </div>

                        @if (count($items) > 1)
                            <div class="mt-2 flex justify-end">
                                <flux:button type="button" wire:click="removeItem({{ $index }})" variant="subtle" size="sm" icon="trash">
                                    Hapus
                                </flux:button>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="mt-6 flex items-center justify-between border-t border-neutral-200 pt-4 text-sm dark:border-neutral-700">
                <span class="text-neutral-500 dark:text-neutral-400">Perkiraan total</span>
                <span class="text-lg font-semibold">{{ $business->currency }} {{ number_format((float) $this->previewTotal, 0, ',', '.') }}</span>
            </div>
        </section>

        <div class="flex flex-wrap justify-end gap-2">
            <flux:button type="submit" wire:loading.attr="disabled">Simpan draf</flux:button>
            <flux:button type="button" wire:click="saveAndComplete" variant="primary" wire:loading.attr="disabled">
                Simpan & selesaikan
            </flux:button>
        </div>
    </form>
</div>
