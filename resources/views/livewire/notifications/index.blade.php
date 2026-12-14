<?php

use App\Domain\Notifications\NotificationService;
use App\Models\Notification;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    #[Url]
    public string $filter = 'unread';

    #[Computed]
    public function notifications()
    {
        return Notification::query()
            ->where('user_id', Auth::id())
            ->when($this->filter === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->with('business')
            ->latest('created_at')
            ->paginate(15);
    }

    #[Computed]
    public function unreadCount(): int
    {
        return Notification::query()
            ->where('user_id', Auth::id())
            ->whereNull('read_at')
            ->count();
    }

    public function setFilter(string $filter): void
    {
        $this->filter = in_array($filter, ['all', 'unread'], true) ? $filter : 'unread';
        $this->resetPage();
    }

    public function markRead(int $id, NotificationService $notifications): void
    {
        $notification = Notification::query()
            ->where('user_id', Auth::id())
            ->whereKey($id)
            ->first();

        if ($notification !== null) {
            $notifications->markRead(Auth::user(), $notification);
        }

        unset($this->unreadCount);
    }

    public function markAllRead(NotificationService $notifications): void
    {
        $notifications->markAllRead(Auth::user());

        unset($this->unreadCount);
    }
}; ?>

<div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">Notifikasi</flux:heading>
            <flux:subheading>Pembaruan tentang stamp, penukaran, dan keanggotaan Anda.</flux:subheading>
        </div>

        @if ($this->unreadCount > 0)
            <flux:button size="sm" wire:click="markAllRead" icon="check">
                Tandai semua dibaca
            </flux:button>
        @endif
    </div>

    <div class="flex gap-2">
        <flux:button
            size="sm"
            :variant="$filter === 'unread' ? 'primary' : 'filled'"
            wire:click="setFilter('unread')"
        >
            Belum dibaca ({{ $this->unreadCount }})
        </flux:button>
        <flux:button
            size="sm"
            :variant="$filter === 'all' ? 'primary' : 'filled'"
            wire:click="setFilter('all')"
        >
            Semua
        </flux:button>
    </div>

    <section class="rounded-xl border border-neutral-200 bg-white dark:border-neutral-700 dark:bg-neutral-900">
        <div class="divide-y divide-neutral-200 dark:divide-neutral-700">
            @forelse ($this->notifications as $notification)
                <article
                    class="flex items-start gap-3 px-5 py-4 text-sm {{ $notification->isUnread() ? 'bg-neutral-50 dark:bg-neutral-800/40' : '' }}"
                    wire:key="notification-{{ $notification->id }}"
                >
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="font-semibold {{ $notification->isUnread() ? '' : 'text-neutral-600 dark:text-neutral-300' }}">
                                {{ $notification->title }}
                            </p>
                            @if ($notification->isUnread())
                                <span class="h-2 w-2 shrink-0 rounded-full bg-indigo-500" aria-label="Belum dibaca"></span>
                            @endif
                        </div>

                        @if ($notification->business)
                            <p class="mt-0.5 text-xs font-medium text-neutral-500 dark:text-neutral-400">
                                {{ $notification->business->name }}
                            </p>
                        @endif

                        @if ($notification->body)
                            <p class="mt-1 text-neutral-600 dark:text-neutral-300">{{ $notification->body }}</p>
                        @endif

                        <p class="mt-1 text-xs text-neutral-400 dark:text-neutral-500">
                            {{ $notification->created_at->diffForHumans() }}
                        </p>
                    </div>

                    @if ($notification->isUnread())
                        <flux:button
                            size="xs"
                            ghost
                            icon="check"
                            wire:click="markRead({{ $notification->id }})"
                            aria-label="Tandai dibaca"
                        >
                            Baca
                        </flux:button>
                    @endif
                </article>
            @empty
                <p class="px-5 py-8 text-sm text-neutral-500 dark:text-neutral-400">
                    {{ $filter === 'unread' ? 'Tidak ada notifikasi baru.' : 'Belum ada notifikasi.' }}
                </p>
            @endforelse
        </div>
    </section>

    <div>
        {{ $this->notifications->links() }}
    </div>
</div>
