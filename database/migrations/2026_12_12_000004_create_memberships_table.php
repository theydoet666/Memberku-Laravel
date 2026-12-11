<?php

use App\Domain\Membership\Enums\MembershipSource;
use App\Domain\Membership\Enums\MembershipStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->string('member_number', 100);
            $table->enum('status', array_column(MembershipStatus::cases(), 'value'))->default(MembershipStatus::Active->value);
            $table->enum('source', array_column(MembershipSource::cases(), 'value'))->default(MembershipSource::SelfSignup->value);
            $table->timestamp('joined_at');
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'customer_id'], 'uq_membership_customer_business');
            $table->unique(['business_id', 'member_number'], 'uq_membership_number');
            $table->index(['business_id', 'status'], 'idx_membership_business_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
    }
};
