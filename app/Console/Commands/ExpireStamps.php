<?php

namespace App\Console\Commands;

use App\Domain\Loyalty\StampExpiryService;
use Illuminate\Console\Command;

class ExpireStamps extends Command
{
    protected $signature = 'memberku:expire-stamps';

    protected $description = 'Membuat entri expiry untuk lot stamp yang sudah kedaluwarsa';

    public function handle(StampExpiryService $expiry): int
    {
        $count = $expiry->expireDue();

        $this->info("{$count} lot stamp kedaluwarsa diproses.");

        return self::SUCCESS;
    }
}
