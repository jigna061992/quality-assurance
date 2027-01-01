<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('industry_template_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->comment('Who made the change')->constrained()->nullOnDelete();
            $table->string('action', 50);
            $table->string('record_type', 50)->comment('Table of the record');
            $table->unsignedBigInteger('record_id');
            $table->string('record_label')->comment('Readable even when the record is gone');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['industry_template_id', 'record_type', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
