<?php

use App\Domain\Tenant\BusinessInvitationService;
use App\Models\BusinessInvitation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public string $token = '';
    public BusinessInvitation $invitation;
    public bool $expired = false;

    public function mount(string $token, BusinessInvitationService $invitations): void
    {
        $this->token = $token;

        $invitation = $invitations->findByToken($token);

        abort_if($invitation === null, 404);
        abort_unless($invitation->isFor(Auth::user()), 403);

        $this->invitation = $invitation->load('business', 'inviter');
        $this->expired = $invitation->isExpired();
    }

    public function accept(BusinessInvitationService $invitations): void
    {
        try {
            $membership = $invitations->accept($this->token, Auth::user());
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return;
        }

        session()->flash('status', 'Anda sekarang menjadi bagian dari '.$membership->business->name.'.');

        $this->redirectRoute('business.dashboard', ['business' => $membership->business], navigate: true);
    }

    public function decline(BusinessInvitationService $invitations): void
    {
        try {
            $invitations->decline($this->token, Auth::user());
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return;
        }

        session()->flash('status', 'Undangan ditolak.');

        $this->redirectRoute('dashboard', navigate: true);
    }
}; ?>

<div class="mx-auto flex w-full max-w-2xl flex-1 flex-col justify-center gap-6">
    <div class="rounded-2xl border border-neutral-200 bg-white p-8 dark:border-neutral-700 dark:bg-neutral-900">
        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-neutral-500 dark:text-neutral-400">
            Undangan staff
        </p>

        @if ($expired)
            <h1 class="mt-2 text-xl font-semibold">Undangan sudah kedaluwarsa</h1>
            <p class="mt-2 text-sm leading-relaxed text-neutral-600 dark:text-neutral-400">
                Minta owner atau manager usaha untuk mengirim ulang undangan dari halaman Tim usaha.
            </p>

            <div class="mt-6">
                <flux:button :href="route('dashboard')" wire:navigate>Kembali ke akun saya</flux:button>
            </div>
        @else
            <h1 class="mt-2 text-2xl font-semibold">{{ $invitation->business->name }}</h1>
            <p class="mt-2 text-sm leading-relaxed text-neutral-600 dark:text-neutral-400">
                {{ $invitation->inviter?->name ?? 'Owner' }} mengundang Anda bergabung dengan role
                <span class="font-semibold text-neutral-900 dark:text-white">{{ $invitation->role->label() }}</span>.
            </p>

            <dl class="mt-6 space-y-3 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-neutral-500 dark:text-neutral-400">Usaha</dt>
                    <dd class="text-right font-medium">{{ $invitation->business->name }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-neutral-500 dark:text-neutral-400">Role</dt>
                    <dd class="text-right font-medium">{{ $invitation->role->label() }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-neutral-500 dark:text-neutral-400">Berlaku sampai</dt>
                    <dd class="text-right font-medium">{{ $invitation->expires_at->format('d M Y H:i') }} UTC</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-neutral-500 dark:text-neutral-400">Ditujukan ke</dt>
                    <dd class="text-right font-medium">{{ $invitation->email }}</dd>
                </div>
            </dl>

            @error('invitation')
                <p class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">
                    {{ $message }}
                </p>
            @enderror

            <div class="mt-8 flex flex-wrap gap-3">
                <flux:button variant="primary" wire:click="accept" wire:loading.attr="disabled">
                    Terima undangan
                </flux:button>

                <flux:button variant="danger" wire:click="decline" wire:confirm="Tolak undangan ini?" wire:loading.attr="disabled">
                    Tolak
                </flux:button>
            </div>
        @endif
    </div>
</div>
