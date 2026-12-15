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
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->decimal('price_amount', 12, 2)->default(0);
            $table->char('currency', 3)->default('IDR');
            $table->string('billing_interval', 20)->default('monthly');
            $table->unsignedSmallInteger('trial_days')->default(14);
            $table->unsignedSmallInteger('staff_limit')->nullable();
            $table->unsignedInteger('member_limit')->nullable();
            $table->unsignedSmallInteger('program_limit')->nullable();
            $table->unsignedInteger('monthly_transaction_limit')->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
            $table->index('is_default');
        });

        $now = now();
        $features = json_encode([
            'loyalty',
            'rewards',
            'reports',
            'audit',
            'import',
            'export',
        ]);

        DB::table('subscription_plans')->insert([
            [
                'code' => 'starter',
                'name' => 'Starter',
                'description' => 'Paket awal untuk usaha yang baru bergabung. Kuota dapat ditingkatkan tanpa kehilangan data.',
                'price_amount' => 0,
                'currency' => 'IDR',
                'billing_interval' => 'monthly',
                'trial_days' => 14,
                'staff_limit' => 25,
                'member_limit' => 5000,
                'program_limit' => 25,
                'monthly_transaction_limit' => 20000,
                'features' => $features,
                'is_active' => true,
                'is_default' => true,
                'sort_order' => 10,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'growth',
                'name' => 'Growth',
                'description' => 'Untuk usaha berkembang dengan beberapa cabang operasional dan volume transaksi tinggi.',
                'price_amount' => 149000,
                'currency' => 'IDR',
                'billing_interval' => 'monthly',
                'trial_days' => 14,
                'staff_limit' => 100,
                'member_limit' => 25000,
                'program_limit' => 100,
                'monthly_transaction_limit' => 100000,
                'features' => $features,
                'is_active' => true,
                'is_default' => false,
                'sort_order' => 20,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'scale',
                'name' => 'Scale',
                'description' => 'Kuota tidak dibatasi untuk jaringan usaha besar. Harga dan kontrak ditinjau bersama tim platform.',
                'price_amount' => 399000,
                'currency' => 'IDR',
                'billing_interval' => 'monthly',
                'trial_days' => 14,
                'staff_limit' => null,
                'member_limit' => null,
                'program_limit' => null,
                'monthly_transaction_limit' => null,
                'features' => $features,
                'is_active' => true,
                'is_default' => false,
                'sort_order' => 30,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_plans');
    }
};
