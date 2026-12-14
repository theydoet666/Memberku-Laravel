<?php

use App\Domain\Loyalty\Enums\AccumulationMode;
use App\Domain\Loyalty\Enums\ExpiryMode;
use App\Domain\Loyalty\Enums\ProgramStatus;
use App\Domain\Loyalty\Enums\StackingMode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->enum('status', array_column(ProgramStatus::cases(), 'value'))
                ->default(ProgramStatus::Draft->value);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->enum('accumulation_mode', array_column(AccumulationMode::cases(), 'value'))
                ->default(AccumulationMode::DeductCost->value);
            $table->enum('expiry_mode', array_column(ExpiryMode::cases(), 'value'))
                ->default(ExpiryMode::Never->value);
            $table->unsignedInteger('expiry_days')->nullable();
            $table->timestamp('expiry_at')->nullable();
            $table->enum('stacking_mode', array_column(StackingMode::cases(), 'value'))
                ->default(StackingMode::HighestOnly->value);
            $table->smallInteger('priority')->default(100);
            $table->decimal('minimum_transaction_amount', 14, 2)->nullable();
            $table->unsignedInteger('max_stamps_per_transaction')->nullable();
            $table->unsignedInteger('current_version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'status'], 'idx_program_business_status');
            $table->index(['business_id', 'starts_at', 'ends_at'], 'idx_program_period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_programs');
    }
};
