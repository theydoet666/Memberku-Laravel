<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Schedule::command('memberku:expire-memberships')->dailyAt('00:05');
Schedule::command('memberku:expire-stamps')->dailyAt('00:15');
Schedule::command('memberku:expire-redemptions')->everyMinute()->withoutOverlapping();
