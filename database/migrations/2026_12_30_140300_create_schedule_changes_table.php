<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audit of the schedule. created_at is the time of the change; rows are never updated.
     */
    public function up(): void
    {
        Schema::create('schedule_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('work_order_step_id')->constrained()->restrictOnDelete();
            $table->string('action', 20)->comment('scheduled, moved, affected or removed');
            $table->foreignId('machine_id')->constrained()->restrictOnDelete();
            $table->foreignId('previous_machine_id')->nullable()->constrained('machines')->restrictOnDelete();
            $table->dateTime('previous_start_at')->nullable();
            $table->dateTime('new_start_at')->nullable();
            $table->dateTime('previous_end_at')->nullable();
            $table->dateTime('new_end_at')->nullable();
            $table->string('reason')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('schedule_changes');
    }
};
