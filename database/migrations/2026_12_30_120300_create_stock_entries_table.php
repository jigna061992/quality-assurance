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
        Schema::create('stock_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('material_batch_id')->constrained()->restrictOnDelete();
            $table->string('type', 20)->comment('received, issued, returned, adjusted or status_changed');
            $table->decimal('quantity', 18, 6)->comment('Positive: into stock. Negative: out of stock');
            $table->decimal('balance_after', 18, 6)->comment('Quantity left in the batch');
            $table->string('reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->date('entry_date');
            $table->uuid('submission_key')->comment('One per submitted form, so that a repeated submit is refused');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['submission_key', 'material_batch_id']);
            $table->index(['item_id', 'type']);
            $table->index('entry_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_entries');
    }
};
