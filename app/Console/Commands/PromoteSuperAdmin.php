<?php

namespace App\Console\Commands;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Enums\UserStatus;
use App\Models\User;
use Illuminate\Console\Command;

class PromoteSuperAdmin extends Command
{
    protected $signature = 'memberku:promote-super-admin {email : Email akun yang dipromosikan}';

    protected $description = 'Memberikan role platform super_admin kepada akun yang sudah terdaftar';

    public function handle(ActivityLogger $logger): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error("Akun dengan email {$email} tidak ditemukan. Daftarkan akun terlebih dahulu.");

            return self::FAILURE;
        }

        $user->forceFill([
            'platform_role' => PlatformRole::SuperAdmin->value,
            'status' => UserStatus::Active->value,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        $logger->log('platform.super_admin.promoted', null, null, $user, [
            'user_id' => $user->getKey(),
        ]);

        $this->info("Akun {$email} sekarang memiliki role platform super_admin.");

        return self::SUCCESS;
    }
}
