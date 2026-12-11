<?php

use App\Domain\Identity\Enums\UserStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 32)->nullable()->after('email');
            $table->string('platform_role', 32)->nullable()->after('password');
            $table->enum('status', array_column(UserStatus::cases(), 'value'))
                ->default(UserStatus::Pending->value)
                ->after('platform_role');

            $table->index('status');
            $table->index('platform_role');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropIndex(['platform_role']);
            $table->dropColumn(['phone', 'platform_role', 'status']);
        });
    }
};
