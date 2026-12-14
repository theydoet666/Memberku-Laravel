<?php

use App\Domain\Transactions\Enums\TransactionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('membership_id')->constrained()->restrictOnDelete();
            $table->string('transaction_number', 64);
            $table->string('idempotency_key', 100)->nullable();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->decimal('refunded_amount', 14, 2)->default(0);
            $table->char('currency', 3)->default('IDR');
            $table->enum('status', array_column(TransactionStatus::cases(), 'value'))
                ->default(TransactionStatus::Draft->value);
            $table->timestamp('occurred_at');
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->json('rule_snapshot')->nullable();
            $table->unsignedInteger('reversed_stamps')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'transaction_number'], 'uq_transaction_number');
            $table->unique(['business_id', 'idempotency_key'], 'uq_transaction_idempotency');
            $table->index(['business_id', 'occurred_at'], 'idx_transaction_business_date');
            $table->index(['business_id', 'membership_id', 'occurred_at'], 'idx_transaction_membership');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
