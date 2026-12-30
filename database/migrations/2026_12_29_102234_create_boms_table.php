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
        Schema::create('boms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('items')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 20)->default('draft')->comment('draft, active or inactive');
            $table->decimal('base_quantity', 18, 6);
            $table->string('unit', 20);
            $table->date('effective_date');
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // NULL unless the BOM is active, so the unique index allows many draft and
            // inactive versions but only one active BOM per product.
            $table->unsignedBigInteger('active_product_id')
                ->nullable()
                ->storedAs("CASE WHEN status = 'active' THEN product_id END");

            $table->unique(['product_id', 'version']);
            $table->unique('active_product_id', 'boms_one_active_per_product_unique');
            $table->index(['product_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('boms');
    }
};
