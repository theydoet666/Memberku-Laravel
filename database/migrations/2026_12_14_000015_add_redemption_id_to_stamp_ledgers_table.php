<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stamp_ledgers', function (Blueprint $table) {
            $table->foreignId('redemption_id')
                ->nullable()
                ->after('transaction_id')
                ->constrained('reward_redemptions')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stamp_ledgers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('redemption_id');
        });
    }
};
