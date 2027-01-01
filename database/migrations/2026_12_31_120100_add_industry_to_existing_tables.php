<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Records below these, such as routing steps and finished lots, belong to the industry of their parent. */
    private const TABLES = [
        'items', 'machine_groups', 'machine_types', 'machines', 'processes', 'defects', 'inspection_plans', 'shifts', 'calendar_exceptions',
        'boms', 'work_orders', 'material_requests', 'material_batches', 'stock_entries',
    ];

    /** Tables whose code only has to be unique within an industry. */
    private const CODED = ['items', 'machine_groups', 'machine_types', 'machines', 'processes', 'defects', 'inspection_plans'];

    private const WITH_CUSTOM_VALUES = ['boms', 'work_orders', 'inspections'];

    /**
     * Everything that exists so far belongs to Engineering & Auto Parts.
     */
    public function up(): void
    {
        $engineeringId = DB::table('industry_templates')->where('slug', 'engineering')->value('id');

        foreach ([...self::TABLES, 'users', 'roles'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $column = $table->foreignId('industry_template_id')->nullable()->after('id');

                if ($name === 'users') {
                    $column->comment('The only industry of this user');
                }

                $column->constrained()->restrictOnDelete();
            });

            DB::table($name)->update(['industry_template_id' => $engineeringId]);
        }

        foreach (self::CODED as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unique(['industry_template_id', 'code']);
                $table->dropUnique(['code']);
            });
        }

        Schema::table('roles', function (Blueprint $table) {
            $table->unique(['industry_template_id', 'name', 'guard_name']);
            $table->dropUnique(['name', 'guard_name']);
        });

        foreach (self::WITH_CUSTOM_VALUES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->json('custom_values')->nullable()->comment('Values of the custom fields of the industry');
            });
        }

        // SQLite would rebuild each table for this; the models always fill the column.
        if (DB::getDriverName() !== 'sqlite') {
            foreach ([...self::TABLES, 'roles'] as $name) {
                Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('industry_template_id')->nullable(false)->change());
            }
        }
    }

    /**
     * Works only while Engineering is the only industry with data: codes may repeat between industries.
     */
    public function down(): void
    {
        foreach (self::WITH_CUSTOM_VALUES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('custom_values'));
        }

        Schema::table('roles', fn (Blueprint $table) => $table->unique(['name', 'guard_name']));

        foreach (self::CODED as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->unique('code'));
        }

        foreach ([...self::TABLES, 'users', 'roles'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropForeign(['industry_template_id']);

                if ($name === 'roles') {
                    $table->dropUnique(['industry_template_id', 'name', 'guard_name']);
                } elseif (in_array($name, self::CODED, true)) {
                    $table->dropUnique(['industry_template_id', 'code']);
                }

                $table->dropColumn('industry_template_id');
            });
        }
    }
};
