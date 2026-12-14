<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stamp_lot_consumptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('loyalty_wallet_id')->constrained('loyalty_wallets')->restrictOnDelete();
            $table->foreignId('earn_ledger_id')->constrained('stamp_ledgers')->restrictOnDelete();
            $table->foreignId('consumption_ledger_id')->constrained('stamp_ledgers')->restrictOnDelete();
            $table->unsignedBigInteger('consumed_stamps');
            $table->timestamp('consumed_at');
            $table->timestamps();

            $table->index('earn_ledger_id', 'idx_lot_earn_ledger');
            $table->index('consumption_ledger_id', 'idx_lot_consumption_ledger');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stamp_lot_consumptions');
    }
};
