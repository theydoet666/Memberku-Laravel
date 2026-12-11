<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->foreignId('business_category_id')
                ->nullable()
                ->after('slug')
                ->constrained('business_categories')
                ->nullOnDelete();

            $table->string('member_number_prefix', 10)->default('MBR')->after('currency');
            $table->unsignedTinyInteger('member_number_padding')->default(5)->after('member_number_prefix');
            $table->string('member_number_format', 60)->default('{prefix}-{number}')->after('member_number_padding');
            $table->string('brand_color', 7)->nullable()->after('logo_path');
        });

        // Map legacy free-text categories to the new category table before the
        // old column is dropped, so existing tenants keep their grouping.
        $legacyCategories = DB::table('businesses')
            ->select('category')
            ->whereNotNull('category')
            ->distinct()
            ->pluck('category');

        foreach ($legacyCategories as $legacyName) {
            $legacyName = trim((string) $legacyName);

            if ($legacyName === '') {
                continue;
            }

            $slug = Str::slug($legacyName);

            $categoryId = DB::table('business_categories')->where('slug', $slug)->value('id');

            if ($categoryId === null) {
                $categoryId = DB::table('business_categories')->insertGetId([
                    'name' => Str::headline($legacyName),
                    'slug' => $slug,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('businesses')
                ->where('category', $legacyName)
                ->update(['business_category_id' => $categoryId]);
        }

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('category');
            $table->index('business_category_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('category', 100)->default('retail')->after('slug');
            $table->dropForeign(['business_category_id']);
            $table->dropIndex(['business_category_id']);
            $table->dropColumn([
                'business_category_id',
                'member_number_prefix',
                'member_number_padding',
                'member_number_format',
                'brand_color',
            ]);
        });
    }
};
