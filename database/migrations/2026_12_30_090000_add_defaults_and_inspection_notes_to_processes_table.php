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
        Schema::table('processes', function (Blueprint $table) {
            $table->foreignId('default_machine_type_id')->nullable()->after('description')->comment('NULL: the first compatible type is suggested')->constrained('machine_types')->nullOnDelete();
            $table->foreignId('default_machine_id')->nullable()->after('default_machine_type_id')->constrained('machines')->nullOnDelete();
            $table->text('inspection_notes')->nullable()->after('inspection_required');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('processes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_machine_type_id');
            $table->dropConstrainedForeignId('default_machine_id');
            $table->dropColumn('inspection_notes');
        });
    }
};
