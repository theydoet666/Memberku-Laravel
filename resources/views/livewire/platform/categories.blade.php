<?php

use App\Domain\Tenant\BusinessCategoryService;
use App\Models\BusinessCategory;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public string $name = '';
    public string $description = '';

    public ?int $editingId = null;
    public string $editName = '';
    public string $editDescription = '';

    public function mount(): void
    {
        $this->ensureSuperAdmin();
    }

    #[Computed]
    public function categories()
    {
        return BusinessCategory::query()
            ->withCount('businesses')
            ->orderBy('name')
            ->get();
    }

    public function create(BusinessCategoryService $categories): void
    {
        $this->ensureSuperAdmin();

        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $categories->create(Auth::user(), [
            'name' => $this->name,
            'description' => $this->description,
        ]);

        $this->reset('name', 'description');
        unset($this->categories);

        session()->flash('status', 'Kategori usaha ditambahkan.');
    }

    public function startEdit(int $categoryId): void
    {
        $this->ensureSuperAdmin();

        $category = BusinessCategory::query()->findOrFail($categoryId);

        $this->editingId = $category->getKey();
        $this->editName = $category->name;
        $this->editDescription = $category->description ?? '';
    }

    public function cancelEdit(): void
    {
        $this->reset('editingId', 'editName', 'editDescription');
    }

    public function saveEdit(BusinessCategoryService $categories): void
    {
        $this->ensureSuperAdmin();

        if ($this->editingId === null) {
            return;
        }

        $this->validate([
            'editName' => ['required', 'string', 'max:100'],
            'editDescription' => ['nullable', 'string', 'max:1000'],
        ]);

        $category = BusinessCategory::query()->findOrFail($this->editingId);

        $categories->update(Auth::user(), $category, [
            'name' => $this->editName,
            'description' => $this->editDescription,
        ]);

        $this->cancelEdit();
        unset($this->categories);

        session()->flash('status', 'Kategori diperbarui.');
    }

    public function toggleActive(int $categoryId, BusinessCategoryService $categories): void
    {
        $this->ensureSuperAdmin();

        $category = BusinessCategory::query()->findOrFail($categoryId);

        $categories->setActive(Auth::user(), $category, ! $category->is_active);

        unset($this->categories);

        session()->flash('status', 'Status kategori diperbarui.');
    }

    public function deleteCategory(int $categoryId, BusinessCategoryService $categories): void
    {
        $this->ensureSuperAdmin();

        $category = BusinessCategory::query()->findOrFail($categoryId);

        $categories->delete(Auth::user(), $category);

        unset($this->categories);

        session()->flash('status', 'Kategori dihapus.');
    }

    private function ensureSuperAdmin(): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);
    }
}; ?>

<div class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                Platform
            </p>
            <flux:heading size="xl" class="mt-1">Kategori usaha</flux:heading>
            <flux:subheading>Kategori dipakai saat owner mendaftarkan usaha. Nonaktifkan kategori lama agar data tetap valid.</flux:subheading>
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

    @error('category')
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">
            {{ $message }}
        </div>
    @enderror

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <h2 class="text-base font-semibold">Tambah kategori</h2>

        <form wire:submit="create" class="mt-4 grid gap-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)_auto] sm:items-end">
            <flux:input wire:model="name" label="Nama" type="text" required placeholder="Contoh: Pet Shop" />
            <flux:input wire:model="description" label="Deskripsi" type="text" placeholder="Opsional" />

            <flux:button type="submit" variant="primary" icon="plus">Tambah</flux:button>
        </form>
    </section>

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <h2 class="text-base font-semibold">Daftar kategori</h2>

        <div class="mt-4 divide-y divide-neutral-200 dark:divide-neutral-700">
            @foreach ($this->categories as $category)
                <div class="py-4">
                    @if ($editingId === $category->id)
                        <form wire:submit="saveEdit" class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)_auto] sm:items-end">
                            <flux:input wire:model="editName" label="Nama" type="text" required />
                            <flux:input wire:model="editDescription" label="Deskripsi" type="text" />

                            <div class="flex gap-2">
                                <flux:button type="submit" size="sm" variant="primary">Simpan</flux:button>
                                <flux:button type="button" size="sm" wire:click="cancelEdit">Batal</flux:button>
                            </div>
                        </form>
                    @else
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-sm font-medium">{{ $category->name }}</p>
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide {{ $category->is_active ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' : 'bg-neutral-200 text-neutral-600 dark:bg-neutral-700 dark:text-neutral-300' }}">
                                        {{ $category->is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                    <span class="text-xs text-neutral-500 dark:text-neutral-400">
                                        {{ $category->businesses_count }} usaha
                                    </span>
                                </div>
                                <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">
                                    {{ $category->description ?: 'Tanpa deskripsi' }} · /{{ $category->slug }}
                                </p>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <flux:button size="sm" wire:click="startEdit({{ $category->id }})">Ubah</flux:button>
                                <flux:button size="sm" wire:click="toggleActive({{ $category->id }})">
                                    {{ $category->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                </flux:button>
                                <flux:button
                                    size="sm"
                                    variant="danger"
                                    wire:click="deleteCategory({{ $category->id }})"
                                    wire:confirm="Hapus kategori ini? Kategori yang masih dipakai tidak dapat dihapus."
                                >
                                    Hapus
                                </flux:button>
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </section>
</div>
