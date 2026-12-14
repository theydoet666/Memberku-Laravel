<?php

use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Notifications\NotificationService;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component {
    /**
     * @var array<string, array{in_app: bool, email: bool}>
     */
    public array $prefs = [];

    public function mount(): void
    {
        $preferences = Auth::user()->notificationPreferences();

        $this->prefs = [];

        foreach (NotificationType::categories() as $type) {
            $this->prefs[$type->value] = [
                'in_app' => $preferences->wantsInApp($type),
                'email' => $preferences->wantsEmail($type),
            ];
        }
    }

    /**
     * @return list<NotificationType>
     */
    public function categories(): array
    {
        return NotificationType::categories();
    }

    public function save(NotificationService $notifications): void
    {
        $inApp = [];
        $email = [];

        foreach (NotificationType::categories() as $type) {
            $value = $this->prefs[$type->value] ?? ['in_app' => true, 'email' => true];

            if ($value['in_app'] ?? false) {
                $inApp[] = $type->value;
            }

            if ($value['email'] ?? false) {
                $email[] = $type->value;
            }
        }

        $notifications->updatePreferences(Auth::user(), [
            'in_app' => $inApp,
            'email' => $email,
        ]);

        $this->dispatch('notification-preferences-saved');
    }
}; ?>

<div class="flex flex-col items-start">
    @include('partials.settings-heading')

    <x-settings.layout heading="Notifikasi" subheading="Atur kategori notifikasi yang ingin Anda terima di aplikasi dan melalui email">
        <form wire:submit="save" class="my-6 w-full space-y-6">
            <p class="text-sm text-neutral-600 dark:text-neutral-300">
                Preferensi ini berlaku untuk seluruh akun MEMBERKU Anda.
            </p>

            <div class="overflow-hidden rounded-lg border border-neutral-200 dark:border-neutral-700">
                <div class="grid grid-cols-[1fr_auto_auto] items-center gap-4 border-b border-neutral-200 bg-neutral-50 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-neutral-500 dark:border-neutral-700 dark:bg-neutral-800">
                    <span>Kategori</span>
                    <span class="w-16 text-center">In-app</span>
                    <span class="w-16 text-center">Email</span>
                </div>

                @foreach ($this->categories() as $type)
                    <div class="grid grid-cols-[1fr_auto_auto] items-center gap-4 border-b border-neutral-200 px-4 py-3 last:border-b-0 dark:border-neutral-700">
                        <label class="text-sm font-medium" for="pref-{{ $type->value }}">
                            {{ $type->label() }}
                        </label>

                        <div class="flex w-16 justify-center">
                            <flux:checkbox
                                :id="'pref-'.$type->value.'-inapp'"
                                wire:model="prefs.{{ $type->value }}.in_app"
                                aria-label="Notifikasi in-app untuk {{ $type->label() }}"
                            />
                        </div>

                        <div class="flex w-16 justify-center">
                            <flux:checkbox
                                :id="'pref-'.$type->value.'-email'"
                                wire:model="prefs.{{ $type->value }}.email"
                                aria-label="Notifikasi email untuk {{ $type->label() }}"
                            />
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit">{{ __('Simpan') }}</flux:button>

                <x-action-message class="me-3" on="notification-preferences-saved">
                    {{ __('Saved.') }}
                </x-action-message>
            </div>
        </form>
    </x-settings.layout>
</div>
