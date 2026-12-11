<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Platform\PlatformDashboardController;
use App\Http\Controllers\Tenant\BusinessDashboardController;
use App\Http\Controllers\Tenant\BusinessEntryController;
use App\Http\Controllers\Tenant\TeamMemberController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('app', BusinessEntryController::class)->name('business.entry');

    Route::get('app/{business}', BusinessDashboardController::class)
        ->middleware('business.context')
        ->name('business.dashboard');

    Route::get('app/{business}/team/{businessUser}', TeamMemberController::class)
        ->middleware('business.context')
        ->name('business.team.show');

    Route::get('platform', PlatformDashboardController::class)
        ->middleware('super.admin')
        ->name('platform.dashboard');
});

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

require __DIR__.'/auth.php';
