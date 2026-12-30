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
        Schema::create('work_order_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('step_number');
            $table->foreignId('process_id')->nullable()->constrained()->nullOnDelete();
            $table->string('process_name');
            $table->foreignId('machine_group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('machine_group_name')->nullable();
            $table->foreignId('machine_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('machine_type_name')->nullable();
            $table->decimal('setup_minutes', 12, 4)->default(0);
            $table->decimal('run_minutes_per_piece', 12, 4)->default(0);
            $table->decimal('batch_minutes', 12, 4)->default(0);
            $table->boolean('inspection_required')->default(false);
            $table->text('operation_description')->nullable();
            $table->foreignId('machine_id')->nullable()->comment('Assigned machine')->constrained()->nullOnDelete();
            $table->foreignId('operator_id')->nullable()->comment('Assigned operator')->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['work_order_id', 'step_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('work_order_steps');
    }
};
