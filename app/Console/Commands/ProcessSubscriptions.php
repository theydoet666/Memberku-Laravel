<?php

namespace App\Console\Commands;

use App\Domain\Platform\SubscriptionService;
use Illuminate\Console\Command;

class ProcessSubscriptions extends Command
{
    protected $signature = 'memberku:process-subscriptions';

    protected $description = 'Memproses akhir trial, periode jatuh tempo, dan penangguhan langganan';

    public function handle(SubscriptionService $subscriptions): int
    {
        $counts = $subscriptions->processDue();

        $this->info(sprintf(
            'Trial kedaluwarsa: %d, past due: %d, dibatalkan: %d, ditangguhkan: %d.',
            $counts['trial_expired'],
            $counts['past_due'],
            $counts['cancelled'],
            $counts['suspended'],
        ));

        return self::SUCCESS;
    }
}
