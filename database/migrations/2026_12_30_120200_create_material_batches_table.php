<?php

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
        Schema::create('material_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('material_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('batch_number', 100);
            $table->decimal('received_quantity', 18, 6)->comment('In the unit of the item');
            $table->decimal('available_quantity', 18, 6)->comment('Sum of the stock entries of this batch');
            $table->date('received_date');
            $table->date('expiry_date')->nullable();
            $table->string('supplier_name')->nullable();
            $table->string('purchase_reference', 100)->nullable();
            $table->string('quality_status', 20)->default('pending')->comment('pending, accepted, rejected, blocked or expired');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['item_id', 'batch_number']);
            $table->index(['item_id', 'quality_status', 'expiry_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('material_batches');
    }
};
