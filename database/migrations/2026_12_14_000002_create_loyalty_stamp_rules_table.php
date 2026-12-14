<?php

use App\Domain\Loyalty\Enums\RoundingMode;
use App\Domain\Loyalty\Enums\RuleType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_stamp_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('loyalty_program_id')->constrained('loyalty_programs')->restrictOnDelete();
            $table->string('name', 160);
            $table->enum('rule_type', array_column(RuleType::cases(), 'value'));
            $table->smallInteger('priority')->default(100);
            $table->boolean('is_active')->default(true);
            $table->decimal('minimum_amount', 14, 2)->nullable();
            $table->decimal('amount_step', 14, 2)->nullable();
            $table->unsignedInteger('stamps_per_step')->nullable();
            $table->unsignedInteger('stamps_per_transaction')->nullable();
            $table->unsignedInteger('max_stamps_per_transaction')->nullable();
            $table->enum('rounding', array_column(RoundingMode::cases(), 'value'))
                ->default(RoundingMode::Floor->value);
            $table->json('item_rule_json')->nullable();
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->index(
                ['business_id', 'loyalty_program_id', 'is_active', 'priority'],
                'idx_rule_program_active',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_stamp_rules');
    }
};
