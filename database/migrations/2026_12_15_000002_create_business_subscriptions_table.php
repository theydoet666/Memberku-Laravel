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
        Schema::create('business_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained('subscription_plans');
            $table->string('status', 20)->default('trial');
            $table->string('billing_provider', 40)->nullable();
            $table->string('external_customer_id', 190)->nullable();
            $table->string('external_subscription_id', 190)->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->date('current_period_start')->nullable();
            $table->date('current_period_end')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('past_due_at')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->text('billing_notes')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('current_period_end');
            $table->index('trial_ends_at');
        });

        // Grandfather tenants that existed before subscriptions were introduced.
        // New businesses start on a trial through the model observer.
        $defaultPlanId = DB::table('subscription_plans')
            ->where('is_default', true)
            ->value('id');

        if ($defaultPlanId !== null) {
            $periodStart = now()->toDateString();
            $periodEnd = now()->addMonthNoOverflow()->toDateString();

            DB::table('businesses')
                ->select('id')
                ->orderBy('id')
                ->chunkById(200, function ($businesses) use ($defaultPlanId, $periodStart, $periodEnd): void {
                    $rows = [];

                    foreach ($businesses as $business) {
                        $rows[] = [
                            'business_id' => $business->id,
                            'subscription_plan_id' => $defaultPlanId,
                            'status' => 'active',
                            'current_period_start' => $periodStart,
                            'current_period_end' => $periodEnd,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }

                    if ($rows !== []) {
                        DB::table('business_subscriptions')->insert($rows);
                    }
                });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('business_subscriptions');
    }
};
