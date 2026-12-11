<?php

namespace App\Console\Commands;

use App\Domain\Membership\MembershipService;
use Illuminate\Console\Command;

class ExpireMemberships extends Command
{
    protected $signature = 'memberku:expire-memberships';

    protected $description = 'Menandai membership aktif yang tanggal berlakunya sudah lewat menjadi kedaluwarsa';

    public function handle(MembershipService $memberships): int
    {
        $count = $memberships->expireDue();

        $this->info("{$count} membership ditandai kedaluwarsa.");

        return self::SUCCESS;
    }
}
