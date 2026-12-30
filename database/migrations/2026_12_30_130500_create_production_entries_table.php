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
        Schema::create('production_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('work_order_step_id')->constrained()->restrictOnDelete();
            $table->foreignId('machine_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('operator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('ended_at');
            $table->decimal('accepted_quantity', 18, 6)->default(0)->comment('Quantities of a reversing entry are negative');
            $table->decimal('rework_quantity', 18, 6)->default(0);
            $table->decimal('rejected_quantity', 18, 6)->default(0);
            $table->foreignId('rework_step_id')->nullable()->comment('Step that processes the rework quantity again')->constrained('work_order_steps')->restrictOnDelete();
            $table->foreignId('rework_lot_id')->nullable()->comment('Set when the pieces came back from inspection of this lot')->constrained('finished_lots')->restrictOnDelete();
            $table->foreignId('finished_lot_id')->nullable()->comment('Lot of the accepted pieces of the last step')->constrained()->restrictOnDelete();
            $table->string('downtime_reason')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('reverses_entry_id')->nullable()->unique()->constrained('production_entries')->restrictOnDelete();
            $table->uuid('submission_key')->index()->comment('One per submitted form, so that a repeated submit is refused');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('production_entries');
    }
};
