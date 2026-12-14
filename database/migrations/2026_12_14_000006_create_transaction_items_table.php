<?php

use App\Domain\Transactions\Enums\TransactionItemType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('transaction_id')->constrained()->cascadeOnDelete();
            $table->string('item_code', 80)->nullable();
            $table->string('item_name', 180);
            $table->enum('item_type', array_column(TransactionItemType::cases(), 'value'))
                ->default(TransactionItemType::Other->value);
            $table->decimal('quantity', 12, 3)->default(1);
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->decimal('line_total', 14, 2)->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'transaction_id'], 'idx_item_transaction');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_items');
    }
};
