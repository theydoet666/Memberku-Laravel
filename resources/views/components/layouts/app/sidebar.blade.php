<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky stashable class="border-r border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />

            <a href="{{ route('dashboard') }}" class="mr-5 flex items-center space-x-2" wire:navigate>
                <x-app-logo class="size-8" href="#"></x-app-logo>
            </a>

            @php
                $navUser = auth()->user();
                $activeBusinesses = $navUser->activeBusinesses()->orderBy('name')->get();
                $pendingBusinesses = $navUser->businesses()
                    ->wherePivot('status', \App\Domain\Tenant\Enums\BusinessUserStatus::Active->value)
                    ->where('businesses.status', \App\Domain\Tenant\Enums\BusinessStatus::Pending->value)
                    ->orderBy('name')
                    ->get();
                $currentBusiness = request()->route('business');
                $unreadNotifications = $navUser->unreadNotificationsCount();
            @endphp

            <flux:navlist variant="outline">
                <flux:navlist.group heading="Akun" class="grid">
                    <flux:navlist.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>Akun saya</flux:navlist.item>
                    <flux:navlist.item icon="bell" :href="route('notifications.index')" :current="request()->routeIs('notifications.*')" wire:navigate>
                        Notifikasi
                        @if ($unreadNotifications > 0)
                            <span class="ml-auto rounded-full bg-indigo-500 px-2 py-0.5 text-xs font-semibold text-white">{{ $unreadNotifications }}</span>
                        @endif
                    </flux:navlist.item>
                    <flux:navlist.item icon="plus-circle" :href="route('businesses.create')" :current="request()->routeIs('businesses.create')" wire:navigate>Daftarkan usaha</flux:navlist.item>
                </flux:navlist.group>

                @if ($activeBusinesses->isNotEmpty())
                    <flux:navlist.group heading="Usaha saya" class="grid">
                        @foreach ($activeBusinesses as $business)
                            <flux:navlist.item
                                icon="building-storefront"
                                :href="route('business.dashboard', $business)"
                                :current="request()->routeIs('business.dashboard') && $currentBusiness?->is($business)"
                                wire:navigate
                            >
                                {{ $business->name }}
                            </flux:navlist.item>
                        @endforeach
                    </flux:navlist.group>
                @endif

                @if ($pendingBusinesses->isNotEmpty())
                    <flux:navlist.group heading="Menunggu aktivasi" class="grid">
                        @foreach ($pendingBusinesses as $business)
                            <flux:navlist.item
                                icon="clock"
                                :href="route('business.onboarding', $business)"
                                :current="request()->routeIs('business.onboarding') && $currentBusiness?->is($business)"
                                wire:navigate
                            >
                                {{ $business->name }}
                            </flux:navlist.item>
                        @endforeach
                    </flux:navlist.group>
                @endif

                @if ($currentBusiness instanceof \App\Models\Business && ($activeBusinesses->contains($currentBusiness) || $pendingBusinesses->contains($currentBusiness)))
                    <flux:navlist.group heading="Kelola {{ $currentBusiness->name }}" class="grid">
                        @if ($currentBusiness->isActive())
                            <flux:navlist.item
                                icon="squares-2x2"
                                :href="route('business.dashboard', $currentBusiness)"
                                :current="request()->routeIs('business.dashboard')"
                                wire:navigate
                            >Dashboard</flux:navlist.item>
                        @endif

                        @if ($navUser->hasBusinessPermission($currentBusiness, \App\Domain\Tenant\Enums\Permission::StaffView))
                            <flux:navlist.item
                                icon="users"
                                :href="route('business.team', $currentBusiness)"
                                :current="request()->routeIs('business.team*')"
                                wire:navigate
                            >Tim usaha</flux:navlist.item>
                        @endif

                        @if ($currentBusiness->isActive() && $navUser->hasBusinessPermission($currentBusiness, \App\Domain\Tenant\Enums\Permission::MembershipView))
                            <flux:navlist.item
                                icon="identification"
                                :href="route('business.members', $currentBusiness)"
                                :current="request()->routeIs('business.members*')"
                                wire:navigate
                            >Members</flux:navlist.item>
                        @endif

                        @if ($currentBusiness->isActive() && $navUser->hasBusinessPermission($currentBusiness, \App\Domain\Tenant\Enums\Permission::LoyaltyView))
                            <flux:navlist.item
                                icon="star"
                                :href="route('business.loyalty.index', $currentBusiness)"
                                :current="request()->routeIs('business.loyalty*')"
                                wire:navigate
                            >Program loyalitas</flux:navlist.item>
                        @endif

                        @if ($currentBusiness->isActive() && $navUser->hasBusinessPermission($currentBusiness, \App\Domain\Tenant\Enums\Permission::RewardView))
                            <flux:navlist.item
                                icon="gift"
                                :href="route('business.rewards.index', $currentBusiness)"
                                :current="request()->routeIs('business.rewards*')"
                                wire:navigate
                            >Reward</flux:navlist.item>
                        @endif

                        @if ($currentBusiness->isActive() && ($navUser->hasBusinessPermission($currentBusiness, \App\Domain\Tenant\Enums\Permission::RewardRedeem) || $navUser->hasBusinessPermission($currentBusiness, \App\Domain\Tenant\Enums\Permission::RewardManage)))
                            <flux:navlist.item
                                icon="qr-code"
                                :href="route('business.redemptions.index', $currentBusiness)"
                                :current="request()->routeIs('business.redemptions*')"
                                wire:navigate
                            >Penukaran</flux:navlist.item>
                        @endif

                        @if ($currentBusiness->isActive() && $navUser->hasBusinessPermission($currentBusiness, \App\Domain\Tenant\Enums\Permission::TransactionView))
                            <flux:navlist.item
                                icon="receipt-percent"
                                :href="route('business.transactions.index', $currentBusiness)"
                                :current="request()->routeIs('business.transactions*')"
                                wire:navigate
                            >Transaksi</flux:navlist.item>
                        @endif

                        @if ($currentBusiness->isActive() && $navUser->hasBusinessPermission($currentBusiness, \App\Domain\Tenant\Enums\Permission::ReportView))
                            <flux:navlist.item
                                icon="chart-bar"
                                :href="route('business.reports.index', $currentBusiness)"
                                :current="request()->routeIs('business.reports*')"
                                wire:navigate
                            >Laporan</flux:navlist.item>
                        @endif

                        @if ($currentBusiness->isActive() && $navUser->hasBusinessPermission($currentBusiness, \App\Domain\Tenant\Enums\Permission::AuditView))
                            <flux:navlist.item
                                icon="shield-check"
                                :href="route('business.audit.index', $currentBusiness)"
                                :current="request()->routeIs('business.audit*')"
                                wire:navigate
                            >Audit Log</flux:navlist.item>
                        @endif

                        @if ($navUser->hasBusinessPermission($currentBusiness, \App\Domain\Tenant\Enums\Permission::BusinessUpdate))
                            <flux:navlist.item
                                icon="cog-6-tooth"
                                :href="$currentBusiness->isActive() ? route('business.settings', $currentBusiness) : route('business.onboarding', $currentBusiness)"
                                :current="request()->routeIs('business.settings', 'business.onboarding')"
                                wire:navigate
                            >Pengaturan usaha</flux:navlist.item>
                        @endif

                        @if ($currentBusiness->isActive() && $navUser->hasBusinessPermission($currentBusiness, \App\Domain\Tenant\Enums\Permission::BillingView))
                            <flux:navlist.item
                                icon="credit-card"
                                :href="route('business.billing', $currentBusiness)"
                                :current="request()->routeIs('business.billing*')"
                                wire:navigate
                            >Langganan</flux:navlist.item>
                        @endif
                    </flux:navlist.group>
                @endif

                @if ($navUser->isSuperAdmin())
                    <flux:navlist.group heading="Platform" class="grid">
                        <flux:navlist.item icon="shield-check" :href="route('platform.dashboard')" :current="request()->routeIs('platform.dashboard')" wire:navigate>
                            Super Admin
                        </flux:navlist.item>
                        <flux:navlist.item icon="building-storefront" :href="route('platform.businesses')" :current="request()->routeIs('platform.businesses')" wire:navigate>
                            Usaha
                        </flux:navlist.item>
                        <flux:navlist.item icon="rectangle-stack" :href="route('platform.plans')" :current="request()->routeIs('platform.plans')" wire:navigate>
                            Paket
                        </flux:navlist.item>
                        <flux:navlist.item icon="credit-card" :href="route('platform.subscriptions')" :current="request()->routeIs('platform.subscriptions*')" wire:navigate>
                            Langganan
                        </flux:navlist.item>
                        <flux:navlist.item icon="chart-bar" :href="route('platform.usage')" :current="request()->routeIs('platform.usage')" wire:navigate>
                            Pemakaian
                        </flux:navlist.item>
                        <flux:navlist.item icon="server-stack" :href="route('platform.operations')" :current="request()->routeIs('platform.operations')" wire:navigate>
                            Operasional
                        </flux:navlist.item>
                        <flux:navlist.item icon="tag" :href="route('platform.categories')" :current="request()->routeIs('platform.categories')" wire:navigate>
                            Kategori
                        </flux:navlist.item>
                        <flux:navlist.item icon="shield-check" :href="route('platform.audit')" :current="request()->routeIs('platform.audit')" wire:navigate>
                            Audit Platform
                        </flux:navlist.item>
                    </flux:navlist.group>
                @endif
            </flux:navlist>

            <flux:spacer />

            <flux:navlist variant="outline">
                <flux:navlist.item icon="cog-6-tooth" :href="route('settings.profile')" :current="request()->routeIs('settings.*')" wire:navigate>
                    Pengaturan
                </flux:navlist.item>
            </flux:navlist>

            <!-- Desktop User Menu -->
            <flux:dropdown position="bottom" align="start">
                <flux:profile
                    :name="auth()->user()->name"
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevrons-up-down"
                />

                <flux:menu class="w-[220px]">
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                                <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                                    <span
                                        class="flex h-full w-full items-center justify-center rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white"
                                    >
                                        {{ auth()->user()->initials() }}
                                    </span>
                                </span>

                                <div class="grid flex-1 text-left text-sm leading-tight">
                                    <span class="truncate font-semibold">{{ auth()->user()->name }}</span>
                                    <span class="truncate text-xs">{{ auth()->user()->email }}</span>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item href="/settings/profile" icon="cog" wire:navigate>Settings</flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                            {{ __('Log Out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                                <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                                    <span
                                        class="flex h-full w-full items-center justify-center rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white"
                                    >
                                        {{ auth()->user()->initials() }}
                                    </span>
                                </span>

                                <div class="grid flex-1 text-left text-sm leading-tight">
                                    <span class="truncate font-semibold">{{ auth()->user()->name }}</span>
                                    <span class="truncate text-xs">{{ auth()->user()->email }}</span>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item href="/settings/profile" icon="cog" wire:navigate>Settings</flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                            {{ __('Log Out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @fluxScripts
    </body>
</html>
