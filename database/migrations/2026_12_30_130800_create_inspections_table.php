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
        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('finished_lot_id')->constrained()->restrictOnDelete();
            $table->decimal('inspected_quantity', 18, 6)->comment('Accepted + rework + rejected');
            $table->decimal('accepted_quantity', 18, 6);
            $table->decimal('rework_quantity', 18, 6);
            $table->decimal('rejected_quantity', 18, 6);
            $table->foreignId('rework_step_id')->nullable()->constrained('work_order_steps')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->uuid('submission_key')->unique();
            $table->foreignId('inspected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inspections');
    }
};
