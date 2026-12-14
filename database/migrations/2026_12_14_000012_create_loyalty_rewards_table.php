<?php

use App\Domain\Loyalty\Enums\AccumulationMode;
use App\Domain\Rewards\Enums\RewardStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('loyalty_program_id')->constrained('loyalty_programs')->restrictOnDelete();
            $table->string('name', 180);
            $table->text('description')->nullable();
            $table->string('image_path', 500)->nullable();
            $table->unsignedInteger('stamp_cost');
            $table->unsignedInteger('stock_quantity')->nullable();
            $table->unsignedInteger('redeemed_quantity')->default(0);
            $table->unsignedInteger('max_per_member')->nullable();
            $table->timestamp('active_from')->nullable();
            $table->timestamp('active_until')->nullable();
            $table->enum('redemption_mode', array_column(AccumulationMode::cases(), 'value'))->nullable();
            $table->enum('status', array_column(RewardStatus::cases(), 'value'))
                ->default(RewardStatus::Draft->value);
            $table->text('terms')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['business_id', 'status', 'sort_order'], 'idx_reward_catalog');
            $table->index(['business_id', 'loyalty_program_id', 'status'], 'idx_reward_program_status');
        });

        DB::statement(
            'ALTER TABLE loyalty_rewards ADD CONSTRAINT chk_reward_stock '
            .'CHECK (stock_quantity IS NULL OR redeemed_quantity <= stock_quantity)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_rewards');
    }
};
