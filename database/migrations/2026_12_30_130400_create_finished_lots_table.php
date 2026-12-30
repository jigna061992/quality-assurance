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
        Schema::create('finished_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->comment('The product')->constrained()->restrictOnDelete();
            $table->string('lot_number', 20)->comment('FG-A, FG-B and so on within the work order');
            $table->string('batch_key')->comment('Raw material batches in use; another batch starts another lot');
            $table->decimal('quantity', 18, 6)->default(0)->comment('Pieces produced, before inspection');
            $table->date('production_date');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['work_order_id', 'lot_number']);
            $table->unique(['work_order_id', 'batch_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('finished_lots');
    }
};
