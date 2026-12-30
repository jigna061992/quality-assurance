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
        Schema::create('lot_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_entry_id')->constrained()->restrictOnDelete();
            $table->foreignId('finished_lot_id')->nullable()->comment('Null for material of pieces rejected in production')->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('material_batch_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 18, 6)->comment('Material used, in the unit of the item; negative when reversed');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lot_materials');
    }
};
