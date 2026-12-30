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
        Schema::create('processes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('default_setup_minutes', 12, 4)->default(0);
            $table->decimal('default_run_minutes_per_piece', 12, 4)->default(0);
            $table->boolean('is_batch_process')->default(false);
            $table->decimal('default_batch_minutes', 12, 4)->nullable()->comment('NULL: no standard time, enter it on each BOM');
            $table->string('time_unit', 20)->default('minute');
            $table->boolean('inspection_required')->default(false);
            $table->string('status', 20)->default('active')->comment('active or inactive');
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
        Schema::dropIfExists('processes');
    }
};
