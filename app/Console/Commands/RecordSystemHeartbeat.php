<?php

namespace App\Console\Commands;

use App\Models\PlatformHeartbeat;
use Illuminate\Console\Command;

class RecordSystemHeartbeat extends Command
{
    protected $signature = 'memberku:heartbeat';

    protected $description = 'Mencatat heartbeat scheduler untuk monitoring platform';

    public function handle(): int
    {
        PlatformHeartbeat::query()->updateOrCreate(
            ['name' => 'scheduler'],
            [
                'last_seen_at' => now(),
                'metadata' => [
                    'php' => PHP_VERSION,
                    'environment' => app()->environment(),
                ],
            ],
        );

        return self::SUCCESS;
    }
}
