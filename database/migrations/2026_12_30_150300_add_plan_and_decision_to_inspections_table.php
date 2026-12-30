<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            $table->foreignId('inspection_plan_id')->nullable()->after('finished_lot_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('completed')->after('inspection_plan_id')->comment('Only completed inspections count');
            $table->dateTime('inspected_at')->nullable()->after('inspected_by');
            $table->string('photo_path')->nullable()->after('notes');
            $table->foreignId('corrects_inspection_id')->nullable()->after('photo_path')->constrained('inspections')->restrictOnDelete();
            $table->text('correction_reason')->nullable()->after('corrects_inspection_id');
            $table->foreignId('decided_by')->nullable()->after('inspected_at')->comment('Quality Manager who approved or refused')->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable()->after('decided_by');
            $table->text('decision_reason')->nullable()->after('decided_at');

            $table->index(['status', 'inspected_at']);
        });

        DB::table('inspections')->update(['inspected_at' => DB::raw('created_at')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            $table->dropIndex(['status', 'inspected_at']);
            $table->dropConstrainedForeignId('inspection_plan_id');
            $table->dropConstrainedForeignId('corrects_inspection_id');
            $table->dropConstrainedForeignId('decided_by');
            $table->dropColumn(['status', 'inspected_at', 'photo_path', 'correction_reason', 'decided_at', 'decision_reason']);
        });
    }
};
