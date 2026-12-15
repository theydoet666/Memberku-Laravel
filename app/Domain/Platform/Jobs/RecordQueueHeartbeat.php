<?php

namespace App\Domain\Platform\Jobs;

use App\Models\PlatformHeartbeat;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RecordQueueHeartbeat implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        PlatformHeartbeat::query()->updateOrCreate(
            ['name' => 'queue'],
            [
                'last_seen_at' => now(),
                'metadata' => [
                    'connection' => config('queue.default'),
                ],
            ],
        );
    }
}
