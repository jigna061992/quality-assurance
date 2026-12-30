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
        Schema::create('inspection_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained()->restrictOnDelete();
            // Copy of the plan line, so that later changes of the plan do not alter this result.
            $table->unsignedSmallInteger('line_number');
            $table->string('parameter');
            $table->string('type', 20);
            $table->string('unit', 20)->nullable();
            $table->decimal('minimum', 18, 6)->nullable();
            $table->decimal('maximum', 18, 6)->nullable();
            $table->unsignedSmallInteger('sample_number');
            $table->decimal('measured_value', 18, 6)->nullable()->comment('Measured parameters');
            $table->boolean('answer')->nullable()->comment('Yes/No parameters');
            $table->boolean('passed');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['inspection_id', 'line_number', 'sample_number'], 'inspection_results_sample_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inspection_results');
    }
};
