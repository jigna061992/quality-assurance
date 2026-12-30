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
        Schema::table('items', function (Blueprint $table) {
            $table->string('category', 100)->nullable()->after('type')->index();
            $table->decimal('minimum_stock', 18, 6)->default(0)->after('unit');
            $table->boolean('tracks_expiry')->default(false)->after('minimum_stock');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropIndex(['category']);
            $table->dropColumn(['category', 'minimum_stock', 'tracks_expiry']);
        });
    }
};
