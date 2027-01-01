<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Food and Pharma show the standard name with their own name in brackets. The template seeder never
 * changes existing labels, so they are updated here. Labels changed by hand are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->labels() as [$slug, $key, $old, $new]) {
            $this->rename($slug, $key, $old, $new);
        }
    }

    public function down(): void
    {
        foreach ($this->labels() as [$slug, $key, $old, $new]) {
            $this->rename($slug, $key, $new, $old);
        }
    }

    private function rename(string $slug, string $key, string $from, string $to): void
    {
        DB::table('template_labels')
            ->whereIn('industry_template_id', DB::table('industry_templates')->where('slug', $slug)->select('id'))
            ->where('field_key', $key)
            ->where('display_label', $from)
            ->update(['display_label' => $to]);
    }

    /**
     * @return list<array{string, string, string, string}>
     */
    private function labels(): array
    {
        $labels = [];

        foreach (['food' => ['Recipe / Formula', 'Recipes / Formulas'], 'pharma' => ['Formula', 'Formulas']] as $slug => [$one, $many]) {
            array_push(
                $labels,
                [$slug, 'BOM', $one, "BOM ({$one})"],
                [$slug, 'BOMs', $many, "BOMs ({$many})"],
                [$slug, 'BOM Management', $many, "BOM Management ({$one})"],
                [$slug, 'Bill of Materials', $one, "BOM ({$one})"],
                [$slug, 'Bills of Materials', $many, "BOMs ({$many})"],
                [$slug, 'Work Order', 'Batch Order', 'Work Order (Batch Order)'],
                [$slug, 'Work Orders', 'Batch Orders', 'Work Orders (Batch Orders)'],
            );
        }

        return $labels;
    }
};
