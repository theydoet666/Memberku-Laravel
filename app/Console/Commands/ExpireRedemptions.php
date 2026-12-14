<?php

namespace App\Console\Commands;

use App\Domain\Rewards\RedemptionService;
use Illuminate\Console\Command;

class ExpireRedemptions extends Command
{
    protected $signature = 'memberku:expire-redemptions';

    protected $description = 'Menandai penukaran reward pending yang token QR-nya sudah kedaluwarsa';

    public function handle(RedemptionService $redemptions): int
    {
        $count = $redemptions->expirePending();

        $this->info("{$count} penukaran reward kedaluwarsa diproses.");

        return self::SUCCESS;
    }
}
