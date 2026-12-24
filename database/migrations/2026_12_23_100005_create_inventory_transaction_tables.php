<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipts', function (Blueprint $table): void {
            $table->id();
            $table->string('receipt_number', 60)->unique();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->date('receipt_date');
            $table->string('supplier_invoice_no', 100)->nullable();
            $table->string('status', 20)->default('draft');
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->foreignId('reversed_from_id')->nullable()->constrained('goods_receipts')->restrictOnDelete();
            $table->text('reversal_reason')->nullable();
            $table->text('notes')->nullable();
            $table->string('attachment_path', 255)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->index(['warehouse_id', 'receipt_date', 'status'], 'goods_receipts_filter_index');
        });

        Schema::create('goods_receipt_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained('goods_receipts')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('item_batches')->restrictOnDelete();
            $table->foreignId('storage_location_id')->nullable()->constrained('storage_locations')->restrictOnDelete();
            $table->string('batch_number', 100)->nullable();
            $table->date('expiry_date')->nullable();
            $table->foreignId('input_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('input_qty', 15, 4);
            $table->decimal('conversion_factor', 15, 4)->default(1);
            $table->decimal('base_qty', 15, 4);
            $table->decimal('unit_cost', 15, 2)->nullable();
            $table->timestamps();

            $table->index(['goods_receipt_id', 'item_id']);
        });

        Schema::create('goods_issues', function (Blueprint $table): void {
            $table->id();
            $table->string('issue_number', 60)->unique();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->date('issue_date');
            $table->string('issue_type', 40);
            $table->string('recipient_unit', 150)->nullable();
            $table->string('reference_code', 100)->nullable();
            $table->string('status', 20)->default('draft');
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->foreignId('reversed_from_id')->nullable()->constrained('goods_issues')->restrictOnDelete();
            $table->text('reversal_reason')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->index(['warehouse_id', 'issue_date', 'status'], 'goods_issues_filter_index');
            $table->index('issue_type');
        });

        Schema::create('goods_issue_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('goods_issue_id')->constrained('goods_issues')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('item_batches')->restrictOnDelete();
            $table->foreignId('input_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('input_qty', 15, 4);
            $table->decimal('conversion_factor', 15, 4)->default(1);
            $table->decimal('base_qty', 15, 4);
            $table->decimal('unit_cost', 15, 2)->nullable();
            $table->timestamps();

            $table->index(['goods_issue_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_issue_items');
        Schema::dropIfExists('goods_issues');
        Schema::dropIfExists('goods_receipt_items');
        Schema::dropIfExists('goods_receipts');
    }
};
