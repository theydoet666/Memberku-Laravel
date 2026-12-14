<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Platform\PlatformDashboardController;
use App\Http\Controllers\Tenant\BusinessDashboardController;
use App\Http\Controllers\Tenant\BusinessEntryController;
use App\Http\Controllers\Tenant\ReportExportDownloadController;
use App\Http\Controllers\Tenant\TeamMemberController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
    Volt::route('settings/notifications', 'settings.notifications')->name('settings.notifications');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('app', BusinessEntryController::class)->name('business.entry');

    Volt::route('businesses/create', 'business.register')->name('businesses.create');

    Volt::route('onboarding/{business}', 'business.settings')
        ->middleware('onboarding.context')
        ->name('business.onboarding');

    Volt::route('invitations/{token}', 'invitations.show')
        ->middleware('throttle:20,1')
        ->name('invitations.show');

    Volt::route('join/{business}', 'membership.join')
        ->middleware('throttle:20,1')
        ->name('membership.join');

    Volt::route('my/memberships/{membership}', 'membership.card')
        ->name('membership.card');

    Volt::route('my/memberships/{membership}/history', 'membership.history')
        ->name('membership.history');

    Volt::route('my/memberships/{membership}/rewards', 'membership.rewards')
        ->name('membership.rewards');

    Volt::route('notifications', 'notifications.index')
        ->name('notifications.index');
});

Route::middleware(['auth', 'verified', 'business.context'])->group(function () {
    Route::get('app/{business}', BusinessDashboardController::class)
        ->name('business.dashboard');

    Volt::route('app/{business}/settings', 'business.settings')
        ->name('business.settings');

    Volt::route('app/{business}/team', 'business.team')
        ->name('business.team');

    Route::get('app/{business}/team/{businessUser}', TeamMemberController::class)
        ->name('business.team.show');

    Volt::route('app/{business}/members', 'membership.index')
        ->name('business.members');

    Volt::route('app/{business}/members/scan', 'membership.scan')
        ->name('business.members.scan');

    Volt::route('app/{business}/members/import', 'membership.import')
        ->name('business.members.import');

    Volt::route('app/{business}/members/{membership}', 'membership.show')
        ->name('business.members.show');

    Volt::route('app/{business}/transactions', 'transactions.index')
        ->name('business.transactions.index');

    Volt::route('app/{business}/transactions/create', 'transactions.create')
        ->name('business.transactions.create');

    Volt::route('app/{business}/transactions/{transaction}', 'transactions.show')
        ->name('business.transactions.show');

    Volt::route('app/{business}/loyalty', 'loyalty.index')
        ->name('business.loyalty.index');

    Volt::route('app/{business}/loyalty/{program}', 'loyalty.show')
        ->name('business.loyalty.show');

    Volt::route('app/{business}/rewards', 'rewards.index')
        ->name('business.rewards.index');

    Volt::route('app/{business}/rewards/{reward}', 'rewards.show')
        ->name('business.rewards.show');

    Volt::route('app/{business}/redemptions', 'redemptions.index')
        ->name('business.redemptions.index');

    Volt::route('app/{business}/redemptions/{redemption}', 'redemptions.show')
        ->name('business.redemptions.show');

    Volt::route('app/{business}/reports', 'reports.index')
        ->name('business.reports.index');

    Route::get('app/{business}/reports/exports/{reportExport}/download', ReportExportDownloadController::class)
        ->name('business.reports.exports.download');

    Volt::route('app/{business}/audit', 'audit.index')
        ->name('business.audit.index');
});

Route::middleware(['auth', 'verified', 'super.admin'])->group(function () {
    Route::get('platform', PlatformDashboardController::class)
        ->name('platform.dashboard');

    Volt::route('platform/businesses', 'platform.businesses')
        ->name('platform.businesses');

    Volt::route('platform/categories', 'platform.categories')
        ->name('platform.categories');

    Volt::route('platform/audit', 'platform.audit')
        ->name('platform.audit');
});

require __DIR__.'/auth.php';
