<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $defaults = [
            'Produksi',
            'Gudang / Logistik',
            'QC / QA',
            'Maintenance',
            'HRD / GA',
            'Kantor / Admin',
            'Security',
        ];

        $existingFromVisits = [];
        if (Schema::hasTable('patient_visits')) {
            $existingFromVisits = DB::table('patient_visits')
                ->whereNotNull('department')
                ->where('department', '!=', '')
                ->distinct()
                ->orderBy('department')
                ->pluck('department')
                ->map(fn ($name) => trim((string) $name))
                ->filter(fn (string $name) => $name !== '')
                ->all();
        }

        $now = now();
        $seenLower = [];
        $rows = [];

        foreach (array_merge($defaults, $existingFromVisits) as $name) {
            $key = mb_strtolower($name);
            if (isset($seenLower[$key])) {
                continue;
            }
            $seenLower[$key] = true;
            $rows[] = [
                'name' => $name,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            DB::table('departments')->insert($rows);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('departments');
    }
};
