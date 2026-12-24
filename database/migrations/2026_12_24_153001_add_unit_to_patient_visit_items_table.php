<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_visit_items', function (Blueprint $table): void {
            $table->foreignId('input_unit_id')
                ->nullable()
                ->after('item_id')
                ->constrained('units')
                ->restrictOnDelete();
            $table->decimal('input_qty', 15, 4)
                ->nullable()
                ->after('input_unit_id');
            $table->decimal('conversion_factor', 15, 4)
                ->default(1)
                ->after('input_qty');
        });

        $itemBaseUnits = DB::table('items')->pluck('base_unit_id', 'id');

        DB::table('patient_visit_items')
            ->orderBy('id')
            ->select(['id', 'item_id', 'qty'])
            ->chunkById(200, function ($rows) use ($itemBaseUnits): void {
                foreach ($rows as $row) {
                    $baseUnitId = $itemBaseUnits->get($row->item_id);
                    DB::table('patient_visit_items')
                        ->where('id', $row->id)
                        ->update([
                            'input_unit_id' => $baseUnitId,
                            'input_qty' => $row->qty,
                            'conversion_factor' => 1,
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('patient_visit_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('input_unit_id');
            $table->dropColumn(['input_qty', 'conversion_factor']);
        });
    }
};
