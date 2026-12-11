<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('public_code');
            $table->char('public_code_hash', 64);
            $table->timestamp('issued_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'public_code_hash'], 'uq_card_business_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_cards');
    }
};
