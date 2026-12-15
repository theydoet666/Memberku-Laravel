<?php

use App\Domain\Membership\MembershipService;
use App\Domain\Security\RateLimitGuard;
use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\Enums\Permission;
use App\Models\Business;
use App\Models\Membership;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Business $business;
    public string $code = '';
    public ?Membership $result = null;
    public bool $searched = false;

    public function mount(Business $business, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless($context->can(Permission::MembershipView), 403);

        $this->business = $business;
    }

    public function scan(MembershipService $memberships): void
    {
        app(RateLimitGuard::class)->attempt(
            'member-scan',
            (string) Auth::id().':'.$this->business->getKey(),
            30,
            60,
            'code',
            'Terlalu banyak pencarian member.',
        );

        $this->validate([
            'code' => ['required', 'string', 'max:200'],
        ]);

        $this->result = $memberships->findByIdentityCode($this->business, $this->code);
        $this->searched = true;
        $this->reset('code');
    }
}; ?>

<div class="mx-auto flex w-full max-w-xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $business->name }}
            </p>
            <flux:heading size="xl" class="mt-1">Scan member</flux:heading>
            <flux:subheading>Cari member dari kode QR identitas. Hanya untuk lookup, bukan memberi stamp.</flux:subheading>
        </div>

        <flux:button :href="route('business.members', $business)" wire:navigate icon="arrow-left">
            Members
        </flux:button>
    </div>

    <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
        <form wire:submit="scan" class="space-y-4">
            <flux:input wire:model="code" label="Kode QR" type="text" placeholder="Tempel atau scan kode identitas member..." autofocus />
            @error('code')
                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
            @enderror

            <flux:button type="submit" variant="primary" icon="qr-code" class="w-full" wire:loading.attr="disabled">
                Cari member
            </flux:button>
        </form>
    </section>

    @if ($searched)
        @if ($result)
            <section class="rounded-xl border border-emerald-200 bg-emerald-50 p-5 dark:border-emerald-500/30 dark:bg-emerald-500/10">
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <p class="text-sm font-semibold">{{ $result->customer->name }}</p>
                        <p class="mt-0.5 font-mono text-xs text-neutral-600 dark:text-neutral-300">{{ $result->member_number }}</p>
                    </div>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold uppercase tracking-wide {{ $result->status->isActive() ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' : 'bg-neutral-200 text-neutral-600 dark:bg-neutral-700 dark:text-neutral-300' }}">
                        {{ $result->status->label() }}
                    </span>
                </div>

                <flux:button :href="route('business.members.show', [$business, $result])" wire:navigate variant="primary" size="sm" class="mt-4">
                    Lihat detail member
                </flux:button>
            </section>
        @else
            <section class="rounded-xl border border-neutral-200 bg-white p-5 text-sm text-neutral-500 dark:border-neutral-700 dark:bg-neutral-900 dark:text-neutral-400">
                Kode tidak dikenali pada usaha ini. Pastikan member berada di tenant yang sama.
            </section>
        @endif
    @endif
</div>
