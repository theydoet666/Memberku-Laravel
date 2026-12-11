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
        Schema::create('business_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('slug', 120)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();

        DB::table('business_categories')->insertOrIgnore([
            ['name' => 'Retail & Toko', 'slug' => 'retail', 'description' => 'Toko ritel, minimarket, dan produk fisik.', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Food & Beverage', 'slug' => 'food-beverage', 'description' => 'Restoran, kafe, dan usaha kuliner.', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Salon & Spa', 'slug' => 'salon-spa', 'description' => 'Salon rambut, perawatan tubuh, dan spa.', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Laundry', 'slug' => 'laundry', 'description' => 'Layanan cuci pakaian dan binatu.', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Fitness & Kebugaran', 'slug' => 'fitness', 'description' => 'Gym, studio yoga, dan pusat kebugaran.', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Bengkel & Otomotif', 'slug' => 'bengkel-otomotif', 'description' => 'Servis kendaraan dan layanan otomotif.', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Jasa & Layanan', 'slug' => 'jasa-layanan', 'description' => 'Jasa profesional dan layanan umum.', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Lainnya', 'slug' => 'lainnya', 'description' => 'Kategori usaha lain.', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('business_categories');
    }
};
