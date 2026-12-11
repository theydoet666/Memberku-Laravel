<?php

use App\Domain\Tenant\BusinessContext;
use App\Domain\Tenant\BusinessInvitationService;
use App\Domain\Tenant\BusinessUserService;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Domain\Tenant\Enums\Permission;
use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Models\BusinessUser;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Business $business;
    public bool $canManage = false;
    public string $inviteEmail = '';
    public string $inviteRole = 'staff';

    public function mount(Business $business, BusinessContext $context): void
    {
        abort_unless($context->business->is($business), 404);
        abort_unless($context->can(Permission::StaffView), 403);

        $this->business = $business;
        $this->canManage = $context->can(Permission::StaffManage);
    }

    #[Computed]
    public function members()
    {
        return $this->business->businessUsers()
            ->with('user')
            ->orderByRaw("FIELD(role, 'owner', 'manager', 'staff')")
            ->orderBy('id')
            ->get();
    }

    #[Computed]
    public function invitations()
    {
        return $this->business->invitations()
            ->with('inviter')
            ->whereNull('accepted_at')
            ->whereNull('declined_at')
            ->whereNull('cancelled_at')
            ->latest()
            ->get();
    }

    public function invite(BusinessInvitationService $invitations): void
    {
        $this->authorizeManage();

        $validated = $this->validate([
            'inviteEmail' => ['required', 'email', 'max:190'],
            'inviteRole' => ['required', 'in:manager,staff'],
        ]);

        try {
            $invitations->invite(
                $this->business,
                Auth::user(),
                $validated['inviteEmail'],
                BusinessRole::from($validated['inviteRole']),
            );
        } catch (\Illuminate\Validation\ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $target = match ($field) {
                    'email' => 'inviteEmail',
                    'role' => 'inviteRole',
                    default => 'inviteEmail',
                };

                foreach ($messages as $message) {
                    $this->addError($target, $message);
                }
            }

            return;
        }

        $this->reset('inviteEmail');
        $this->inviteRole = 'staff';

        unset($this->members, $this->invitations);

        session()->flash('status', 'Undangan dikirim ke email tersebut.');
    }

    public function changeRole(int $membershipId, string $role, BusinessUserService $users): void
    {
        $this->authorizeManage();

        $membership = $this->findMembership($membershipId);

        $users->changeRole($this->business, $membership, BusinessRole::from($role), Auth::user());

        unset($this->members);

        session()->flash('status', 'Role staff diperbarui.');
    }

    public function deactivate(int $membershipId, BusinessUserService $users): void
    {
        $this->authorizeManage();

        $users->deactivate($this->business, $this->findMembership($membershipId), Auth::user());

        unset($this->members, $this->invitations);

        session()->flash('status', 'Akses staff dinonaktifkan.');
    }

    public function reactivate(int $membershipId, BusinessUserService $users): void
    {
        $this->authorizeManage();

        $users->reactivate($this->business, $this->findMembership($membershipId), Auth::user());

        unset($this->members);

        session()->flash('status', 'Akses staff diaktifkan kembali.');
    }

    public function cancelInvitation(int $invitationId, BusinessInvitationService $invitations): void
    {
        $this->authorizeManage();

        $invitations->cancel($this->business, $this->findInvitation($invitationId), Auth::user());

        unset($this->members, $this->invitations);

        session()->flash('status', 'Undangan dibatalkan.');
    }

    public function resendInvitation(int $invitationId, BusinessInvitationService $invitations): void
    {
        $this->authorizeManage();

        $invitations->resend($this->business, $this->findInvitation($invitationId), Auth::user());

        unset($this->invitations);

        session()->flash('status', 'Undangan dikirim ulang dengan tautan baru.');
    }

    private function findMembership(int $membershipId): BusinessUser
    {
        return $this->business->businessUsers()->whereKey($membershipId)->firstOrFail();
    }

    private function findInvitation(int $invitationId): BusinessInvitation
    {
        return $this->business->invitations()->whereKey($invitationId)->firstOrFail();
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage, 403);
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
                {{ $business->name }}
            </p>
            <flux:heading size="xl" class="mt-1">Tim usaha</flux:heading>
            <flux:subheading>Kelola akses staff khusus untuk usaha ini. Role tidak berlaku lintas usaha.</flux:subheading>
        </div>

        <flux:button :href="route('business.dashboard', $business)" wire:navigate icon="arrow-left">
            Dashboard
        </flux:button>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
        <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-base font-semibold">Anggota</h2>
                <span class="text-xs text-neutral-500 dark:text-neutral-400">{{ $this->members->count() }} akun</span>
            </div>

            <div class="mt-4 divide-y divide-neutral-200 dark:divide-neutral-700">
                @foreach ($this->members as $member)
                    <div class="flex flex-wrap items-center justify-between gap-3 py-4">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="text-sm font-medium">{{ $member->user->name }}</p>
                                <span class="rounded-full border border-neutral-300 px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-neutral-600 dark:border-neutral-600 dark:text-neutral-300">
                                    {{ $member->role->label() }}
                                </span>
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide
                                    {{ $member->status === BusinessUserStatus::Active ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' : '' }}
                                    {{ $member->status === BusinessUserStatus::Invited ? 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300' : '' }}
                                    {{ $member->status === BusinessUserStatus::Inactive ? 'bg-neutral-200 text-neutral-600 dark:bg-neutral-700 dark:text-neutral-300' : '' }}
                                ">
                                    {{ $member->status->label() }}
                                </span>
                            </div>
                            <p class="mt-1 truncate text-xs text-neutral-500 dark:text-neutral-400">{{ $member->user->email }}</p>
                        </div>

                        @if ($canManage && $member->role !== BusinessRole::Owner)
                            <div class="flex flex-wrap items-center gap-2">
                                <select
                                    wire:change="changeRole({{ $member->id }}, $event.target.value)"
                                    class="rounded-lg border border-neutral-300 bg-white px-2 py-1.5 text-xs font-medium text-neutral-700 dark:border-neutral-600 dark:bg-neutral-800 dark:text-neutral-200"
                                    aria-label="Ubah role {{ $member->user->name }}"
                                >
                                    <option value="manager" @selected($member->role === BusinessRole::Manager)>Manager</option>
                                    <option value="staff" @selected($member->role === BusinessRole::Staff)>Staff</option>
                                </select>

                                @if ($member->status === BusinessUserStatus::Active)
                                    <flux:button size="sm" variant="danger" wire:click="deactivate({{ $member->id }})" wire:confirm="Nonaktifkan akses staff ini?">
                                        Nonaktifkan
                                    </flux:button>
                                @elseif ($member->status === BusinessUserStatus::Inactive)
                                    <flux:button size="sm" wire:click="reactivate({{ $member->id }})">
                                        Aktifkan
                                    </flux:button>
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        <div class="space-y-6">
            @if ($canManage)
                <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                    <h2 class="text-base font-semibold">Undang staff</h2>
                    <p class="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                        Akun harus sudah terdaftar di MEMBERKU.
                    </p>

                    <form wire:submit="invite" class="mt-4 space-y-4">
                        <flux:input wire:model="inviteEmail" label="Email" type="email" required placeholder="staff@email.test" />
                        <flux:select wire:model="inviteRole" label="Role">
                            <flux:select.option value="staff">Staff</flux:select.option>
                            <flux:select.option value="manager">Manager</flux:select.option>
                        </flux:select>

                        <flux:button type="submit" variant="primary" icon="paper-airplane" class="w-full" wire:loading.attr="disabled">
                            Kirim undangan
                        </flux:button>
                    </form>
                </section>
            @endif

            <section class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900">
                <h2 class="text-base font-semibold">Undangan</h2>

                @if ($this->invitations->isEmpty())
                    <p class="mt-3 text-sm text-neutral-500 dark:text-neutral-400">Belum ada undangan.</p>
                @else
                    <div class="mt-4 space-y-3">
                        @foreach ($this->invitations as $invitation)
                            <div class="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-3 text-sm dark:border-neutral-700 dark:bg-neutral-800/60">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="truncate font-medium">{{ $invitation->email }}</p>
                                    <span class="shrink-0 text-[11px] font-semibold uppercase tracking-wide {{ $invitation->isExpired() ? 'text-red-600 dark:text-red-400' : 'text-amber-600 dark:text-amber-400' }}">
                                        {{ $invitation->isExpired() ? 'Kedaluwarsa' : 'Menunggu' }}
                                    </span>
                                </div>
                                <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">
                                    {{ $invitation->role->label() }} · berlaku s.d. {{ $invitation->expires_at->format('d M Y H:i') }}
                                </p>

                                @if ($canManage)
                                    <div class="mt-3 flex flex-wrap gap-2">
                                        <flux:button size="sm" wire:click="resendInvitation({{ $invitation->id }})">
                                            Kirim ulang
                                        </flux:button>

                                        @if ($invitation->isPending())
                                            <flux:button size="sm" variant="danger" wire:click="cancelInvitation({{ $invitation->id }})" wire:confirm="Batalkan undangan ini?">
                                                Batalkan
                                            </flux:button>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>
    </div>
</div>
