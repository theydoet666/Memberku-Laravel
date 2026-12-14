<?php

namespace App\Console\Commands;

use App\Domain\Loyalty\WalletReconciliationService;
use Illuminate\Console\Command;

class ReconcileLoyaltyWallets extends Command
{
    protected $signature = 'memberku:reconcile-loyalty-wallets {--fix : Perbaiki saldo wallet yang tidak sesuai ledger}';

    protected $description = 'Membandingkan saldo wallet stamp dengan total ledger';

    public function handle(WalletReconciliationService $reconciliation): int
    {
        $mismatches = $reconciliation->inspect();

        if ($mismatches === []) {
            $this->info('Semua saldo wallet sesuai dengan ledger.');

            return self::SUCCESS;
        }

        $this->table(
            ['Wallet', 'Business', 'Tersimpan', 'Seharusnya', 'Selisih'],
            array_map(static fn (array $row): array => [
                $row['wallet_id'],
                $row['business_id'],
                $row['stored'],
                $row['expected'],
                $row['difference'],
            ], $mismatches),
        );

        if (! $this->option('fix')) {
            $this->warn(count($mismatches).' wallet tidak sesuai. Jalankan dengan --fix untuk memperbaiki.');

            return self::FAILURE;
        }

        $fixed = $reconciliation->fix();

        $this->info("{$fixed} wallet diperbaiki.");

        return self::SUCCESS;
    }
}
