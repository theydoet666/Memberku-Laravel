<?php

use App\Domain\Platform\Jobs\RecordQueueHeartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Schedule::command('memberku:expire-memberships')->dailyAt('00:05');
Schedule::command('memberku:expire-stamps')->dailyAt('00:15');
Schedule::command('memberku:expire-redemptions')->everyMinute()->withoutOverlapping();
Schedule::command('memberku:process-subscriptions')->dailyAt('00:30')->withoutOverlapping();
Schedule::command('memberku:heartbeat')->everyMinute()->withoutOverlapping();
Schedule::job(new RecordQueueHeartbeat)->everyMinute()->withoutOverlapping();
Schedule::command('memberku:check-platform-health')->everyFiveMinutes()->withoutOverlapping();
