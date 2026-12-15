<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('subscription_usage_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('metric', 32);
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedBigInteger('used_value')->default(0);
            $table->timestamps();

            $table->unique(['business_id', 'metric', 'period_start'], 'subscription_usage_period_unique');
            $table->index(['business_id', 'period_end'], 'subscription_usage_period_end_index');
        });

        // Seed the current period transaction counter for grandfathered tenants.
        DB::table('business_subscriptions')
            ->select(['id', 'business_id', 'current_period_start', 'current_period_end'])
            ->orderBy('id')
            ->chunkById(200, function ($subscriptions): void {
                $rows = [];

                foreach ($subscriptions as $subscription) {
                    if ($subscription->current_period_start === null || $subscription->current_period_end === null) {
                        continue;
                    }

                    $used = DB::table('transactions')
                        ->where('business_id', $subscription->business_id)
                        ->where('status', 'completed')
                        ->whereBetween('completed_at', [
                            $subscription->current_period_start.' 00:00:00',
                            $subscription->current_period_end.' 23:59:59',
                        ])
                        ->count();

                    $rows[] = [
                        'business_id' => $subscription->business_id,
                        'metric' => 'transactions',
                        'period_start' => $subscription->current_period_start,
                        'period_end' => $subscription->current_period_end,
                        'used_value' => $used,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }

                if ($rows !== []) {
                    DB::table('subscription_usage_counters')->insert($rows);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_usage_counters');
    }
};
