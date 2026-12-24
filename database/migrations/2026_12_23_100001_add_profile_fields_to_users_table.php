<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('phone', 40)->nullable()->after('email');
            $table->string('job_title', 100)->default('Perawat Klinik')->after('phone');
            $table->boolean('is_active')->default(true)->after('job_title');
            $table->json('preferences')->nullable()->after('is_active');
            $table->timestamp('last_login_at')->nullable()->after('preferences');

            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['is_active']);
            $table->dropColumn(['phone', 'job_title', 'is_active', 'preferences', 'last_login_at']);
        });
    }
};
