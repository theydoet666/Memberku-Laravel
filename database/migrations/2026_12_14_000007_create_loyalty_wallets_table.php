<?php

use App\Domain\Loyalty\Enums\WalletStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('membership_id')->constrained()->restrictOnDelete();
            $table->foreignId('loyalty_program_id')->constrained('loyalty_programs')->restrictOnDelete();
            $table->unsignedInteger('cycle_number')->default(1);
            $table->bigInteger('balance_stamps')->default(0);
            $table->unsignedBigInteger('lifetime_earned')->default(0);
            $table->unsignedBigInteger('lifetime_redeemed')->default(0);
            $table->enum('status', array_column(WalletStatus::cases(), 'value'))
                ->default(WalletStatus::Active->value);
            $table->timestamps();

            $table->unique(
                ['business_id', 'membership_id', 'loyalty_program_id', 'cycle_number'],
                'uq_wallet_cycle',
            );
            $table->index(['business_id', 'membership_id'], 'idx_wallet_membership');
        });

        DB::statement('ALTER TABLE loyalty_wallets ADD CONSTRAINT chk_wallet_balance CHECK (balance_stamps >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_wallets');
    }
};
