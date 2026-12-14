<?php

use App\Domain\Loyalty\Enums\LedgerEntryType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stamp_ledgers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('loyalty_wallet_id')->constrained('loyalty_wallets')->restrictOnDelete();
            $table->foreignId('membership_id')->constrained()->restrictOnDelete();
            $table->foreignId('loyalty_program_id')->constrained('loyalty_programs')->restrictOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('entry_type', array_column(LedgerEntryType::cases(), 'value'));
            $table->bigInteger('stamps_delta');
            $table->bigInteger('balance_after')->nullable();
            $table->string('source_type', 64)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('idempotency_key', 100)->nullable();
            $table->json('rule_snapshot')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at');
            $table->timestamp('created_at')->nullable();

            $table->unique(['business_id', 'idempotency_key'], 'uq_ledger_idempotency');
            $table->index(['business_id', 'loyalty_wallet_id', 'posted_at'], 'idx_ledger_wallet_date');
            $table->index(['business_id', 'membership_id', 'posted_at'], 'idx_ledger_membership_date');
            $table->index(['business_id', 'expires_at', 'entry_type'], 'idx_ledger_expiry');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stamp_ledgers');
    }
};
