<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('storage_location_id')->nullable()->constrained('storage_locations')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->restrictOnDelete();
            $table->string('batch_number', 100);
            $table->date('expiry_date')->nullable();
            $table->decimal('qty_received', 15, 4)->default(0);
            $table->decimal('qty_remaining', 15, 4)->default(0);
            $table->decimal('unit_cost', 15, 2)->nullable();
            $table->date('received_date');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['warehouse_id', 'item_id', 'batch_number'], 'item_batches_wh_item_batch_unique');
            $table->index(['warehouse_id', 'item_id', 'status', 'expiry_date', 'received_date'], 'item_batches_fefo_index');
            $table->index(['status', 'expiry_date'], 'item_batches_expiry_index');
        });

        Schema::create('stock_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('item_batches')->restrictOnDelete();
            $table->string('balance_key', 120)->unique();
            $table->decimal('qty_on_hand', 15, 4)->default(0);
            $table->decimal('avg_unit_cost', 15, 2)->nullable();
            $table->timestamp('last_movement_at')->nullable();
            $table->timestamps();

            $table->index(['warehouse_id', 'item_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('item_batches')->restrictOnDelete();
            $table->string('movement_type', 32);
            $table->string('reference_type', 64);
            $table->unsignedBigInteger('reference_id');
            $table->string('reference_number', 64);
            $table->decimal('qty_before', 15, 4);
            $table->decimal('qty_change', 15, 4);
            $table->decimal('qty_after', 15, 4);
            $table->decimal('unit_cost', 15, 2)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('moved_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['warehouse_id', 'item_id', 'moved_at'], 'stock_movements_wh_item_moved_index');
            $table->index(['reference_type', 'reference_id'], 'stock_movements_reference_index');
            $table->index(['batch_id', 'moved_at'], 'stock_movements_batch_moved_index');
            $table->index(['movement_type', 'moved_at'], 'stock_movements_type_moved_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('item_batches');
    }
};
