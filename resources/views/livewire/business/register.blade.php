<?php

use App\Domain\Tenant\BusinessService;
use App\Models\BusinessCategory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public string $name = '';
    public string $slug = '';
    public bool $slugEdited = false;
    public ?int $business_category_id = null;
    public string $description = '';
    public ?string $email = null;
    public ?string $phone = null;
    public ?string $address = null;
    public string $timezone = 'Asia/Jakarta';
    public string $currency = 'IDR';

    public function mount(): void
    {
        $this->email = Auth::user()->email;
        $this->phone = Auth::user()->phone;
    }

    public function updatedName(): void
    {
        if (! $this->slugEdited) {
            $this->slug = Str::slug($this->name);
        }
    }

    public function updatedSlug(): void
    {
        $this->slugEdited = true;
        $this->slug = Str::slug($this->slug);
    }

    public function create(BusinessService $businesses): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:180'],
            'slug' => ['required', 'string', 'max:190', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'unique:businesses,slug'],
            'business_category_id' => [
                'required',
                'integer',
                Rule::exists('business_categories', 'id')->where('is_active', true),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:500'],
            'timezone' => ['required', 'string', 'in:Asia/Jakarta,Asia/Makassar,Asia/Jayapura,UTC'],
            'currency' => ['required', 'string', 'in:IDR,USD,SGD,MYR'],
        ]);

        $business = $businesses->createForOwner(Auth::user(), $validated);

        session()->flash('status', 'Usaha berhasil dibuat. Lengkapi profil dan tunggu aktivasi super admin.');

        $this->redirectRoute('business.onboarding', ['business' => $business], navigate: true);
    }
}; ?>

<div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6">
    <div>
        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
            Onboarding usaha
        </p>
        <flux:heading size="xl" class="mt-1">Daftarkan usaha Anda</flux:heading>
        <flux:subheading>
            Setelah dibuat, usaha berstatus menunggu aktivasi. Anda tetap bisa melengkapi profil
            sebelum super admin mengaktifkannya.
        </flux:subheading>
    </div>

    <form wire:submit="create" class="space-y-5 rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <div class="grid gap-5 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <flux:input wire:model.live.debounce.300ms="name" label="Nama usaha" type="text" name="name" required autofocus placeholder="Contoh: Kopi Nusantara" />
            </div>

            <div class="sm:col-span-2">
                <flux:input wire:model.blur="slug" label="Slug URL" type="text" name="slug" required description="Huruf kecil, angka, dan tanda hubung. Digunakan pada alamat /app/{slug}." placeholder="kopi-nusantara" />
            </div>

            <div class="sm:col-span-2">
                <flux:select wire:model="business_category_id" label="Kategori usaha" required>
                    <flux:select.option value="">Pilih kategori</flux:select.option>
                    @foreach (BusinessCategory::query()->where('is_active', true)->orderBy('name')->get() as $category)
                        <flux:select.option value="{{ $category->id }}">{{ $category->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="sm:col-span-2">
                <flux:textarea wire:model="description" label="Deskripsi singkat" name="description" rows="3" placeholder="Ceritakan singkat tentang usaha Anda." />
            </div>

            <flux:input wire:model="email" label="Email usaha" type="email" name="email" placeholder="halo@usaha.test" />
            <flux:input wire:model="phone" label="Telepon usaha" type="tel" name="phone" placeholder="08xxxxxxxxxx" />

            <div class="sm:col-span-2">
                <flux:textarea wire:model="address" label="Alamat" name="address" rows="2" placeholder="Alamat lengkap usaha." />
            </div>

            <flux:select wire:model="timezone" label="Zona waktu">
                <flux:select.option value="Asia/Jakarta">Asia/Jakarta (WIB)</flux:select.option>
                <flux:select.option value="Asia/Makassar">Asia/Makassar (WITA)</flux:select.option>
                <flux:select.option value="Asia/Jayapura">Asia/Jayapura (WIT)</flux:select.option>
                <flux:select.option value="UTC">UTC</flux:select.option>
            </flux:select>

            <flux:select wire:model="currency" label="Mata uang">
                <flux:select.option value="IDR">IDR — Rupiah</flux:select.option>
                <flux:select.option value="USD">USD — Dollar</flux:select.option>
                <flux:select.option value="SGD">SGD — Singapore Dollar</flux:select.option>
                <flux:select.option value="MYR">MYR — Ringgit</flux:select.option>
            </flux:select>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-neutral-200 pt-5 dark:border-neutral-700">
            <p class="text-xs leading-relaxed text-neutral-500 dark:text-neutral-400">
                Anda otomatis menjadi owner usaha ini. Undangan staff tersedia setelah usaha aktif.
            </p>

            <flux:button type="submit" variant="primary" icon="plus" wire:loading.attr="disabled">
                Buat usaha
            </flux:button>
        </div>
    </form>
</div>
