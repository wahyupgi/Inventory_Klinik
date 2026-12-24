<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_visits', function (Blueprint $table): void {
            $table->id();
            $table->string('visit_number', 40)->unique();
            $table->date('visit_date');
            $table->string('employee_name', 150);
            $table->string('employee_id_number', 60)->nullable();
            $table->string('department', 120)->nullable();
            $table->text('complaint');
            $table->text('treatment_notes')->nullable();
            $table->foreignId('goods_issue_id')->nullable()->constrained('goods_issues')->nullOnDelete();
            $table->foreignId('handled_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('visit_date');
            $table->index('department');
        });

        Schema::create('patient_visit_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('patient_visit_id')->constrained('patient_visits')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->decimal('qty', 15, 4);
            $table->string('dosage_notes', 150)->nullable();
            $table->timestamps();

            $table->index(['patient_visit_id', 'item_id'], 'patient_visit_items_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_visit_items');
        Schema::dropIfExists('patient_visits');
    }
};
