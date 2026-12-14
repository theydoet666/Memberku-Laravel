<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('redemption_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('reward_redemption_id')->unique()->constrained('reward_redemptions')->restrictOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('created_at');

            $table->index(['business_id', 'expires_at', 'consumed_at'], 'idx_redemption_token_expiry');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('redemption_tokens');
    }
};
