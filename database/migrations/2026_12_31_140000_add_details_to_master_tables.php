<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->string('material_type', 100)->nullable()->after('category')->comment('For example Sheet or Rod');
            $table->string('grade', 100)->nullable()->after('material_type');
            $table->text('specification')->nullable()->after('grade');
            $table->decimal('thickness', 12, 4)->nullable()->after('specification');
            $table->decimal('width', 12, 4)->nullable()->after('thickness');
            $table->decimal('length', 12, 4)->nullable()->after('width');
            $table->string('dimension_unit', 10)->nullable()->after('length')->comment('Of thickness, width and length');
            $table->string('other_dimensions')->nullable()->after('dimension_unit');
        });

        Schema::table('machines', function (Blueprint $table) {
            $table->text('specifications')->nullable()->after('description');
        });

        Schema::table('processes', function (Blueprint $table) {
            $table->string('category', 100)->nullable()->after('name');
        });

        Schema::table('stock_entries', function (Blueprint $table) {
            $table->decimal('requested_quantity', 18, 6)->nullable()->after('balance_after')->comment('Stock Outward only: requested for the whole issue, which can take several batches');
        });
    }

    public function down(): void
    {
        Schema::table('items', fn (Blueprint $table) => $table->dropColumn(['material_type', 'grade', 'specification', 'thickness', 'width', 'length', 'dimension_unit', 'other_dimensions']));
        Schema::table('machines', fn (Blueprint $table) => $table->dropColumn('specifications'));
        Schema::table('processes', fn (Blueprint $table) => $table->dropColumn('category'));
        Schema::table('stock_entries', fn (Blueprint $table) => $table->dropColumn('requested_quantity'));
    }
};
