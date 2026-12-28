<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_visits', function (Blueprint $table): void {
            $table->string('check_in_time', 5)->nullable()->after('visit_date');
            $table->string('check_out_time', 5)->nullable()->after('check_in_time');
        });
    }

    public function down(): void
    {
        Schema::table('patient_visits', function (Blueprint $table): void {
            $table->dropColumn(['check_in_time', 'check_out_time']);
        });
    }
};
