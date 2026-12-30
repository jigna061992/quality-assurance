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
        Schema::create('work_order_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('step_number')->nullable()->comment('Routing step that uses the material');
            $table->decimal('quantity_per_base', 18, 6)->comment('Copy of the BOM line');
            $table->decimal('base_quantity', 18, 6)->comment('Base quantity of the BOM');
            $table->decimal('wastage_percent', 8, 4)->default(0);
            $table->string('unit', 20)->comment('Unit of the BOM line');
            $table->decimal('required_quantity', 18, 6)->comment('In the unit of the BOM line');
            $table->decimal('stock_quantity', 18, 6)->comment('The same requirement in the unit of the item');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('work_order_materials');
    }
};
