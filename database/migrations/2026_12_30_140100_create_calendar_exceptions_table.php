<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Holidays stop the whole factory for a calendar day. Unavailability stops one machine.
     */
    public function up(): void
    {
        Schema::create('calendar_exceptions', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->comment('holiday or unavailable');
            $table->foreignId('machine_id')->nullable()->comment('Only for unavailable')->constrained()->restrictOnDelete();
            $table->string('name')->comment('Holiday name, or reason why the machine is unavailable');
            $table->text('description')->nullable();
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['type', 'start_at']);
            $table->index(['machine_id', 'start_at', 'end_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('calendar_exceptions');
    }
};
