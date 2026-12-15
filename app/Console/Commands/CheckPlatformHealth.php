<?php

namespace App\Console\Commands;

use App\Domain\Loyalty\WalletReconciliationService;
use App\Domain\Platform\PlatformOperationsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CheckPlatformHealth extends Command
{
    protected $signature = 'memberku:check-platform-health';

    protected $description = 'Periksa kesehatan scheduler, queue worker, failed jobs, dan konsistensi wallet-ledger';

    public function handle(
        PlatformOperationsService $operations,
        WalletReconciliationService $reconciliation,
    ): int {
        $overview = $operations->overview();
        $mismatches = $reconciliation->inspect();
        $issues = [];

        if (($overview['scheduler']['status'] ?? 'missing') !== 'healthy') {
            $issues[] = 'Scheduler heartbeat status: '.($overview['scheduler']['status'] ?? 'missing');
        }

        if (($overview['queue_worker']['status'] ?? 'missing') !== 'healthy') {
            $issues[] = 'Queue worker heartbeat status: '.($overview['queue_worker']['status'] ?? 'missing');
        }

        $failedJobs = (int) ($overview['queue']['failed'] ?? 0);
        if ($failedJobs > 0) {
            $issues[] = "Failed jobs terdeteksi: {$failedJobs}";
        }

        if ($mismatches !== []) {
            $issues[] = 'Wallet-ledger mismatch terdeteksi: '.count($mismatches).' wallet';
        }

        if ($issues !== []) {
            Log::warning('platform.health.alert', [
                'issues' => $issues,
                'scheduler_status' => $overview['scheduler']['status'] ?? 'missing',
                'queue_worker_status' => $overview['queue_worker']['status'] ?? 'missing',
                'failed_jobs' => $failedJobs,
                'wallet_mismatches' => count($mismatches),
            ]);

            foreach ($issues as $issue) {
                $this->warn($issue);
            }

            return self::FAILURE;
        }

        $this->info('Platform health OK.');

        return self::SUCCESS;
    }
}
