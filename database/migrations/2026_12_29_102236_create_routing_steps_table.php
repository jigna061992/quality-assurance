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
        Schema::create('routing_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bom_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('step_number');
            $table->string('process_name');
            $table->foreignId('machine_group_id')->constrained()->restrictOnDelete();
            $table->decimal('setup_minutes', 12, 4)->default(0);
            $table->decimal('run_minutes_per_piece', 12, 4)->default(0);
            $table->boolean('inspection_required')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['bom_id', 'step_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('routing_steps');
    }
};
