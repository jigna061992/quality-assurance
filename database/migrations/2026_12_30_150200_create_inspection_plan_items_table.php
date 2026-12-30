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
        Schema::create('inspection_plan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_number');
            $table->string('parameter')->comment('What to check');
            $table->string('type', 20)->comment('measured or yes_no');
            $table->string('unit', 20)->nullable();
            $table->decimal('minimum', 18, 6)->nullable();
            $table->decimal('maximum', 18, 6)->nullable();
            $table->unsignedSmallInteger('sample_size')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['inspection_plan_id', 'line_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inspection_plan_items');
    }
};
