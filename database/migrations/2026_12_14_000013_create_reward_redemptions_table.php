<?php

use App\Domain\Loyalty\Enums\AccumulationMode;
use App\Domain\Rewards\Enums\RedemptionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reward_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('membership_id')->constrained()->restrictOnDelete();
            $table->foreignId('loyalty_program_id')->constrained('loyalty_programs')->restrictOnDelete();
            $table->foreignId('loyalty_reward_id')->constrained('loyalty_rewards')->restrictOnDelete();
            $table->foreignId('loyalty_wallet_id')->constrained('loyalty_wallets')->restrictOnDelete();
            $table->string('redemption_number', 64);
            $table->unsignedInteger('stamps_charged')->default(0);
            $table->unsignedInteger('stamps_restored')->default(0);
            $table->enum('mode_applied', array_column(AccumulationMode::cases(), 'value'));
            $table->enum('status', array_column(RedemptionStatus::cases(), 'value'))
                ->default(RedemptionStatus::Pending->value);
            $table->timestamp('requested_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('fulfilled_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('confirmed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('fulfilled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('idempotency_key', 100)->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'redemption_number'], 'uq_redemption_number');
            $table->unique(['business_id', 'idempotency_key'], 'uq_redemption_idempotency');
            $table->index(['business_id', 'status', 'requested_at'], 'idx_redemption_business_status');
            $table->index(['business_id', 'membership_id', 'status'], 'idx_redemption_membership');
            $table->index(['business_id', 'loyalty_reward_id', 'status'], 'idx_redemption_reward');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reward_redemptions');
    }
};
