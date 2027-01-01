<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Slug => name. IndustryTemplateSeeder adds the labels, settings and custom fields. */
    private const INDUSTRIES = [
        'engineering' => 'Engineering & Auto Parts',
        'food' => 'Food',
        'pharma' => 'Pharma',
        'plastic' => 'Plastic',
        'textile' => 'Textile',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('industry_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug', 50)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_demo_enabled')->default(true)->comment('Reset Demo deletes all production data of such an industry');
            $table->json('settings')->nullable()->comment('Units, expiry tracking and sample data');
            $table->timestamps();
        });

        Schema::create('template_labels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('industry_template_id')->constrained()->cascadeOnDelete();
            $table->string('module', 30)->comment('bom, work_order, planning or quality');
            $table->string('field_key', 100)->comment('The wording used in the application');
            $table->string('display_label')->comment('The wording shown in this industry');
            $table->timestamps();

            $table->unique(['industry_template_id', 'module', 'field_key']);
        });

        Schema::create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('industry_template_id')->constrained()->cascadeOnDelete();
            $table->string('module', 30)->comment('bom, work_order or quality');
            $table->string('field_name', 50);
            $table->string('field_label');
            $table->string('field_type', 20)->comment('text, number, date or select');
            $table->json('options')->nullable()->comment('Choices of a select');
            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['industry_template_id', 'module', 'field_name']);
        });

        // Engineering data that is already here is real work, so Reset Demo must never delete it.
        $hasRealData = DB::table('items')->exists();

        DB::table('industry_templates')->insert(array_map(fn (string $slug, string $name): array => [
            'slug' => $slug,
            'name' => $name,
            'is_demo_enabled' => ! ($hasRealData && $slug === 'engineering'),
            'created_at' => now(),
            'updated_at' => now(),
        ], array_keys(self::INDUSTRIES), self::INDUSTRIES));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('custom_fields');
        Schema::dropIfExists('template_labels');
        Schema::dropIfExists('industry_templates');
    }
};
