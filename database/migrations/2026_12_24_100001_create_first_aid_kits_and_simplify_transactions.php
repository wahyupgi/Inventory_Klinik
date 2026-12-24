<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('first_aid_kits', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150);
            $table->string('location', 150);
            $table->string('pic_name', 120)->nullable();
            $table->string('kit_type', 30)->default('A');
            $table->unsignedSmallInteger('check_interval_days')->default(30);
            $table->timestamp('last_checked_at')->nullable();
            $table->foreignId('last_checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('last_condition', 30)->default('good');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'last_condition']);
        });

        Schema::create('first_aid_kit_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('first_aid_kit_id')->constrained('first_aid_kits')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->decimal('standard_qty', 15, 4);
            $table->decimal('current_qty', 15, 4)->default(0);
            $table->date('nearest_expiry_date')->nullable();
            $table->timestamps();

            $table->unique(['first_aid_kit_id', 'item_id'], 'first_aid_kit_items_unique');
        });

        Schema::create('first_aid_kit_inspections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('first_aid_kit_id')->constrained('first_aid_kits')->cascadeOnDelete();
            $table->date('inspected_at');
            $table->foreignId('inspected_by')->constrained('users')->restrictOnDelete();
            $table->string('box_condition', 30)->default('good');
            $table->boolean('seal_intact')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['first_aid_kit_id', 'inspected_at'], 'first_aid_kit_inspections_idx');
        });

        Schema::create('first_aid_kit_inspection_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_id')->constrained('first_aid_kit_inspections')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->decimal('standard_qty', 15, 4);
            $table->decimal('actual_qty', 15, 4);
            $table->decimal('shortage_qty', 15, 4)->default(0);
            $table->decimal('expired_or_damaged_qty', 15, 4)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['inspection_id', 'item_id'], 'first_aid_kit_insp_items_idx');
        });

        Schema::create('first_aid_kit_refills', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('first_aid_kit_id')->constrained('first_aid_kits')->cascadeOnDelete();
            $table->foreignId('goods_issue_id')->constrained('goods_issues')->restrictOnDelete();
            $table->foreignId('inspection_id')->nullable()->constrained('first_aid_kit_inspections')->nullOnDelete();
            $table->date('refilled_at');
            $table->foreignId('refilled_by')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['first_aid_kit_id', 'refilled_at'], 'first_aid_kit_refills_idx');
        });

        Schema::table('goods_receipts', function (Blueprint $table): void {
            $table->foreignId('supplier_id')->nullable()->change();
            $table->string('source_name', 150)->nullable()->after('supplier_id');
        });

        Schema::table('goods_issues', function (Blueprint $table): void {
            $table->foreignId('first_aid_kit_id')
                ->nullable()
                ->after('warehouse_id')
                ->constrained('first_aid_kits')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('goods_issues', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('first_aid_kit_id');
        });

        Schema::table('goods_receipts', function (Blueprint $table): void {
            $table->dropColumn('source_name');
            $table->foreignId('supplier_id')->nullable(false)->change();
        });

        Schema::dropIfExists('first_aid_kit_refills');
        Schema::dropIfExists('first_aid_kit_inspection_items');
        Schema::dropIfExists('first_aid_kit_inspections');
        Schema::dropIfExists('first_aid_kit_items');
        Schema::dropIfExists('first_aid_kits');
    }
};
