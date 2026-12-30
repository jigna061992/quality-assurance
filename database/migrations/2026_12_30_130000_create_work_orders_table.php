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
        Schema::create('work_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_type', 20)->comment('customer or stock');
            $table->string('customer_name')->nullable();
            $table->string('customer_order_number', 100)->nullable();
            $table->foreignId('product_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('bom_id')->comment('Refreshed to the active BOM on release, fixed afterwards')->constrained()->restrictOnDelete();
            $table->decimal('order_quantity', 18, 6);
            $table->decimal('extra_quantity', 18, 6)->default(0);
            $table->decimal('planned_quantity', 18, 6)->comment('order_quantity + extra_quantity');
            $table->string('unit', 20);
            $table->date('start_date');
            $table->date('due_date');
            $table->string('priority', 20)->default('normal');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('draft');
            $table->string('status_before_hold', 20)->nullable();
            $table->text('shortage_reason')->nullable()->comment('Why the order was released although material was short');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'due_date']);
            $table->index('customer_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('work_orders');
    }
};
