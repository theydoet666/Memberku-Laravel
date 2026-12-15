<?php

namespace App\Domain\Platform;

use App\Domain\Platform\Enums\SubscriptionStatus;
use App\Models\BusinessSubscription;
use App\Models\PlatformHeartbeat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PlatformOperationsService
{
    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $scheduler = PlatformHeartbeat::query()->where('name', 'scheduler')->first();
        $queueWorker = PlatformHeartbeat::query()->where('name', 'queue')->first();

        return [
            'scheduler' => $this->heartbeat($scheduler, (int) config('platform.scheduler_stale_minutes', 5)),
            'queue_worker' => $this->heartbeat($queueWorker, (int) config('platform.queue_stale_minutes', 10)),
            'queue' => [
                'pending' => DB::table('jobs')->count(),
                'reserved' => DB::table('jobs')->whereNotNull('reserved_at')->count(),
                'oldest_created_at' => $this->timestampToCarbon(DB::table('jobs')->min('created_at')),
                'failed' => DB::table('failed_jobs')->count(),
            ],
            'failed_jobs' => DB::table('failed_jobs')
                ->orderByDesc('failed_at')
                ->limit(10)
                ->get(['id', 'queue', 'payload', 'exception', 'failed_at'])
                ->map(fn (object $job): array => [
                    'id' => $job->id,
                    'queue' => $job->queue,
                    'job' => $this->jobName($job->payload),
                    'exception' => Str::limit((string) $job->exception, 280),
                    'failed_at' => $this->timestampToCarbon($job->failed_at),
                ])
                ->all(),
            'scheduled_commands' => config('platform.scheduled_commands', []),
            'retention' => [
                'backup_days' => (int) config('platform.backup_retention_days', 14),
                'data_days' => (int) config('platform.data_retention_days', 365),
            ],
        ];
    }

    /**
     * @return array<string, int>
     */
    public function subscriptionSummary(): array
    {
        $summary = [];

        foreach (SubscriptionStatus::cases() as $status) {
            $summary[$status->value] = BusinessSubscription::query()
                ->where('status', $status->value)
                ->count();
        }

        return $summary;
    }

    /**
     * @return array{name: string, last_seen_at: Carbon|null, age_minutes: int|null, status: string, label: string}
     */
    private function heartbeat(?PlatformHeartbeat $heartbeat, int $staleMinutes): array
    {
        $lastSeen = $heartbeat?->last_seen_at;

        if ($lastSeen === null) {
            return [
                'name' => $heartbeat?->name ?? 'unknown',
                'last_seen_at' => null,
                'age_minutes' => null,
                'status' => 'missing',
                'label' => 'Belum pernah terdeteksi',
            ];
        }

        $age = (int) $lastSeen->diffInMinutes(now());

        return [
            'name' => $heartbeat->name,
            'last_seen_at' => $lastSeen,
            'age_minutes' => $age,
            'status' => $age > $staleMinutes ? 'stale' : 'healthy',
            'label' => $age > $staleMinutes ? 'Tidak aktif' : 'Berjalan',
        ];
    }

    private function timestampToCarbon(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        // jobs.created_at is a Unix timestamp; failed_jobs.failed_at is a
        // datetime string. Support both so the dashboard stays accurate.
        if (is_numeric($value)) {
            return Carbon::createFromTimestamp((int) $value);
        }

        return Carbon::parse((string) $value);
    }

    private function jobName(?string $payload): string
    {
        if ($payload === null) {
            return 'Unknown job';
        }

        $decoded = json_decode($payload, true);
        $name = is_array($decoded) ? ($decoded['displayName'] ?? $decoded['job'] ?? null) : null;

        return is_string($name) ? class_basename($name) : 'Unknown job';
    }
}
