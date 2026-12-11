<?php

use App\Domain\Tenant\BusinessService;
use App\Models\Business;
use App\Models\BusinessCategory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('components.layouts.app')] class extends Component {
    use WithFileUploads;

    public Business $business;
    public bool $onboarding = false;

    public string $name = '';
    public string $slug = '';
    public ?int $business_category_id = null;
    public ?string $description = null;
    public ?string $email = null;
    public ?string $phone = null;
    public ?string $address = null;
    public string $timezone = 'Asia/Jakarta';
    public string $currency = 'IDR';

    public string $member_number_prefix = 'MBR';
    public int $member_number_padding = 5;
    public string $member_number_format = '{prefix}-{number}';
    public ?string $brand_color = '#18181b';

    public $logo = null;

    public function mount(Business $business): void
    {
        Gate::authorize('update', $business);

        $this->business = $business;
        $this->onboarding = request()->routeIs('business.onboarding');

        $this->name = $business->name;
        $this->slug = $business->slug;
        $this->business_category_id = $business->business_category_id;
        $this->description = $business->description;
        $this->email = $business->email;
        $this->phone = $business->phone;
        $this->address = $business->address;
        $this->timezone = $business->timezone;
        $this->currency = $business->currency;

        $this->member_number_prefix = $business->member_number_prefix;
        $this->member_number_padding = $business->member_number_padding;
        $this->member_number_format = $business->member_number_format;
        $this->brand_color = $business->brand_color;
    }

    public function saveProfile(BusinessService $businesses): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:180'],
            'slug' => [
                'required',
                'string',
                'max:190',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('businesses', 'slug')->ignore($this->business->getKey()),
            ],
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

        $slugChanged = $validated['slug'] !== $this->business->slug;

        $this->business = $businesses->updateProfile($this->business, Auth::user(), $validated);

        session()->flash('status', 'Profil usaha berhasil diperbarui.');

        if ($slugChanged) {
            $this->redirectRoute(
                $this->onboarding ? 'business.onboarding' : 'business.settings',
                ['business' => $this->business->slug],
                navigate: true,
            );
        }
    }

    public function saveSettings(BusinessService $businesses): void
    {
        $validated = $this->validate([
            'member_number_prefix' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9-]+$/'],
            'member_number_padding' => ['required', 'integer', 'between:3,10'],
            'member_number_format' => ['required', 'string', 'max:60'],
            'brand_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $this->business = $businesses->updateSettings($this->business, Auth::user(), $validated);

        session()->flash('status', 'Pengaturan nomor member dan branding disimpan.');
    }

    public function saveLogo(BusinessService $businesses): void
    {
        $this->validate([
            'logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $this->business = $businesses->updateLogo($this->business, Auth::user(), $this->logo);

        $this->reset('logo');

        session()->flash('status', 'Logo usaha berhasil diperbarui.');
    }

    public function logoUrl(): ?string
    {
        return $this->business->logo_path
            ? Storage::disk('public')->url($this->business->logo_path)
            : null;
    }
}; ?>

<div class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $onboarding ? 'Onboarding usaha' : 'Pengaturan usaha' }}
            </p>
            <flux:heading size="xl" class="mt-1">{{ $business->name }}</flux:heading>
            <flux:subheading>
                {{ $business->slug }} · {{ $business->timezone }} · {{ $business->currency }}
            </flux:subheading>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <span class="rounded-full border border-neutral-300 px-3 py-1 text-sm font-medium text-neutral-700 dark:border-neutral-600 dark:text-neutral-300">
                {{ $business->status->label() }}
            </span>

            @if ($business->isActive())
                <flux:button size="sm" :href="route('business.dashboard', $business)" wire:navigate icon="arrow-right">
                    Buka dashboard
                </flux:button>
            @endif
        </div>
    </div>

    @if ($business->isPending())
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-relaxed text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
            Usaha ini menunggu aktivasi super admin. Anda dapat melengkapi profil dan pengaturan sekarang.
            Operasional (transaksi, membership, undangan staff) baru aktif setelah status usaha menjadi aktif.
        </div>
    @endif

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <form wire:submit="saveProfile" class="space-y-5 rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <div>
            <h2 class="text-base font-semibold">Profil usaha</h2>
            <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                Informasi ini tampil pada dashboard, kartu member, dan halaman publik usaha.
            </p>
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <flux:input wire:model="name" label="Nama usaha" type="text" required />
            </div>

            <div class="sm:col-span-2">
                <flux:input wire:model.blur="slug" label="Slug URL" type="text" required description="Mengubah slug akan mengubah alamat halaman usaha." />
            </div>

            <div class="sm:col-span-2">
                <flux:select wire:model="business_category_id" label="Kategori usaha" required>
                    @foreach (BusinessCategory::query()->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $business->business_category_id))->orderBy('name')->get() as $category)
                        <flux:select.option value="{{ $category->id }}">{{ $category->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="sm:col-span-2">
                <flux:textarea wire:model="description" label="Deskripsi" rows="3" />
            </div>

            <flux:input wire:model="email" label="Email usaha" type="email" />
            <flux:input wire:model="phone" label="Telepon usaha" type="tel" />

            <div class="sm:col-span-2">
                <flux:textarea wire:model="address" label="Alamat" rows="2" />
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

        <div class="flex justify-end border-t border-neutral-200 pt-5 dark:border-neutral-700">
            <flux:button type="submit" variant="primary" wire:loading.attr="disabled">Simpan profil</flux:button>
        </div>
    </form>

    <form wire:submit="saveSettings" class="space-y-5 rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <div>
            <h2 class="text-base font-semibold">Nomor member & branding</h2>
            <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                Format nomor member dipakai saat customer bergabung pada Phase 04.
            </p>
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <flux:input wire:model="member_number_prefix" label="Prefix nomor member" type="text" maxlength="10" />
            <flux:input wire:model="member_number_padding" label="Panjang angka" type="number" min="3" max="10" />
            <div class="sm:col-span-2">
                <flux:input wire:model="member_number_format" label="Format tampilan" type="text" description="Gunakan placeholder {prefix} dan {number}." />
            </div>
            <div>
                <flux:input wire:model="brand_color" label="Warna brand" type="text" placeholder="#18181b" description="Format hex, contoh #18181b." />
            </div>
            <div class="flex items-end">
                <div class="w-full rounded-lg border border-dashed border-neutral-300 px-4 py-3 dark:border-neutral-600">
                    <p class="text-xs uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Pratinjau nomor</p>
                    <p class="mt-1 font-mono text-lg font-semibold">
                        {{ str_replace(['{prefix}', '{number}'], [$member_number_prefix ?: 'MBR', str_pad('1', max(1, (int) $member_number_padding), '0', STR_PAD_LEFT)], $member_number_format) }}
                    </p>
                </div>
            </div>
        </div>

        <div class="flex justify-end border-t border-neutral-200 pt-5 dark:border-neutral-700">
            <flux:button type="submit" variant="primary" wire:loading.attr="disabled">Simpan pengaturan</flux:button>
        </div>
    </form>

    <form wire:submit="saveLogo" class="space-y-5 rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <div>
            <h2 class="text-base font-semibold">Logo usaha</h2>
            <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                Format JPG, PNG, atau WEBP. Maksimal 2 MB.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-5">
            @if ($logo)
                <img src="{{ $logo->temporaryUrl() }}" alt="Pratinjau logo" class="h-20 w-20 rounded-xl object-cover" />
            @elseif ($business->logo_path)
                <img src="{{ $this->logoUrl() }}" alt="Logo {{ $business->name }}" class="h-20 w-20 rounded-xl object-cover" />
            @else
                <div class="flex h-20 w-20 items-center justify-center rounded-xl border border-dashed border-neutral-300 text-neutral-400 dark:border-neutral-600">
                    <flux:icon.photo class="size-8" />
                </div>
            @endif

            <div class="flex-1">
                <input
                    type="file"
                    wire:model="logo"
                    accept="image/png,image/jpeg,image/webp"
                    class="block w-full text-sm text-neutral-600 file:mr-4 file:rounded-lg file:border-0 file:bg-neutral-900 file:px-4 file:py-2 file:text-sm file:font-medium file:text-white dark:text-neutral-300 dark:file:bg-white dark:file:text-neutral-900"
                />
                <p class="mt-2 text-xs text-neutral-500 dark:text-neutral-400" wire:loading wire:target="logo">
                    Mengunggah logo...
                </p>
                @error('logo')
                    <p class="mt-2 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <flux:button type="submit" variant="primary" wire:loading.attr="disabled">Unggah</flux:button>
        </div>
    </form>
</div>
