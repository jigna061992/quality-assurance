<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Existing steps keep a NULL process: their free-text name does not identify one process
     * of the master. process_name stays as the name snapshot of every step.
     */
    public function up(): void
    {
        Schema::table('routing_steps', function (Blueprint $table) {
            $table->foreignId('process_id')->nullable()->after('step_number')->constrained()->restrictOnDelete();
            $table->foreignId('machine_type_id')->nullable()->after('machine_group_id')->constrained()->restrictOnDelete();
            $table->foreignId('machine_id')->nullable()->after('machine_type_id')->constrained()->restrictOnDelete();
            $table->decimal('batch_minutes', 12, 4)->default(0)->after('run_minutes_per_piece');
            $table->text('operation_description')->nullable()->after('inspection_required');
        });
    }

    /**
     * Drops the process, machine and batch time chosen on each step.
     */
    public function down(): void
    {
        Schema::table('routing_steps', function (Blueprint $table) {
            $table->dropConstrainedForeignId('process_id');
            $table->dropConstrainedForeignId('machine_type_id');
            $table->dropConstrainedForeignId('machine_id');
            $table->dropColumn(['batch_minutes', 'operation_description']);
        });
    }
};
