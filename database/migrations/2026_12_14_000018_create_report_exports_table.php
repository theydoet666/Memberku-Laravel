<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('report_type', 40);
            $table->json('filters')->nullable();
            $table->string('status', 30)->default('pending');
            $table->string('file_path', 255)->nullable();
            $table->string('file_name', 160)->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'created_at'], 'idx_report_exports_business_date');
            $table->index(['business_id', 'status'], 'idx_report_exports_business_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_exports');
    }
};
