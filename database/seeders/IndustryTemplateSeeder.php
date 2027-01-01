<?php

namespace Database\Seeders;

use App\Models\IndustryTemplate;
use App\Support\CurrentIndustry;
use Illuminate\Database\Seeder;

/**
 * Configuration of the five industries. Safe to run in any environment and more than once: settings,
 * labels and fields that exist are kept, so later changes in the database survive.
 *
 * Sample limits, times and quantities are illustrations for the demo, no manufacturing standards.
 */
class IndustryTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->templates() as $slug => $data) {
            $industry = IndustryTemplate::where('slug', $slug)->firstOrFail();
            $industry->fill([
                'description' => $industry->description ?? $data['description'],
                'settings' => $industry->settings ?? $data['settings'],
            ])->save();

            foreach ($data['labels'] as $module => $labels) {
                foreach ($labels as $key => $label) {
                    $industry->labels()->firstOrCreate(['module' => $module, 'field_key' => $key], ['display_label' => $label]);
                }
            }

            foreach ($data['custom_fields'] as $index => $field) {
                $industry->customFields()->firstOrCreate(['module' => $field['module'], 'field_name' => $field['field_name']], [...$field, 'sort_order' => $index + 1]);
            }
        }

        app(CurrentIndustry::class)->forget();
    }

    /**
     * @return array<string, array{description: string, labels: array<string, array<string, string>>, custom_fields: list<array<string, mixed>>, settings: array<string, mixed>}>
     */
    private function templates(): array
    {
        return [
            'engineering' => $this->engineering(),
            'food' => $this->food(),
            'pharma' => $this->pharma(),
            'plastic' => $this->plastic(),
            'textile' => $this->textile(),
        ];
    }

    /**
     * Uses the catalogue that the steel bracket seeders already have.
     *
     * @return array<string, mixed>
     */
    private function engineering(): array
    {
        $types = [];

        foreach (SteelBracketMachineTypeSeeder::TYPES as $group => $groupTypes) {
            foreach ($groupTypes as $code => [$name, $description]) {
                $types[$code] = [$name, $group, $description];
            }
        }

        $processes = [];

        foreach (SteelBracketProcessSeeder::PROCESSES as $code => [$name, $setup, $run, $description]) {
            $processes[$code] = [
                'name' => $name, 'description' => $description, 'setup' => $setup, 'run' => $run, 'types' => SteelBracketProcessMachineSeeder::COMPATIBLE_TYPES[$code],
                'is_batch' => in_array($code, SteelBracketProcessSeeder::BATCH_PROCESSES, true), 'inspection' => in_array($code, SteelBracketProcessSeeder::INSPECTION_PROCESSES, true),
            ];
        }

        return [
            'description' => 'Piece-based production of metal parts.',
            'labels' => $this->labels('BOM', 'BOMs', 'Work Order', 'Work Orders'),
            'custom_fields' => [],
            'settings' => [
                'units' => ['piece', 'g', 'kg', 'tonne', 'mm', 'cm', 'm', 'ml', 'litre'],
                'requires_expiry' => false,
                'sample' => [
                    'machine_groups' => SteelBracketMachineGroupSeeder::GROUPS,
                    'machine_types' => $types,
                    'machines' => ['CNC-01' => ['CNC Cutting', 'MT-001', 100], 'HP-01' => ['Hydraulic Press', 'MT-013', 80], 'MIG-01' => ['MIG Welding', 'MT-020', 60]],
                    'processes' => $processes,
                    'defects' => DefectSeeder::DEFECTS,
                    'materials' => ['RM-001' => ['Steel', 'kg']],
                    'product' => ['code' => 'SB-10', 'name' => 'Steel Bracket', 'unit' => 'piece'],
                    'bom' => ['base_quantity' => '1', 'steps' => ['SB-002' => 'CUT', 'SB-008' => 'BEND', 'SB-012' => 'WELD'], 'materials' => [['RM-001', '0.4', '0', 10]]],
                    'inspection_plan' => ['code' => 'QP-SB10-FINAL', 'items' => [$this->measured('Length', 'mm', '95', '105'), $this->yesNo('Weld Quality')]],
                    'batches' => [['RM-001', 'RM-0228', '150'], ['RM-001', 'RM-0231', '60']],
                    'order' => ['customer_name' => 'ABC Industries', 'customer_order_number' => 'PO-1001', 'order_quantity' => '500', 'extra_quantity' => '25'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function food(): array
    {
        return [
            'description' => 'Batch-based production with raw material batches and expiry dates.',
            'labels' => $this->labels('BOM (Recipe / Formula)', 'BOMs (Recipes / Formulas)', 'Work Order (Batch Order)', 'Work Orders (Batch Orders)'),
            'custom_fields' => [
                ['module' => 'bom', 'field_name' => 'allergens', 'field_label' => 'Allergens', 'field_type' => 'text'],
                ['module' => 'bom', 'field_name' => 'shelf_life_days', 'field_label' => 'Shelf life (days)', 'field_type' => 'number'],
                ['module' => 'work_order', 'field_name' => 'pack_size', 'field_label' => 'Pack size', 'field_type' => 'select', 'options' => ['100 g', '200 g', '500 g']],
                ['module' => 'quality', 'field_name' => 'lab_reference', 'field_label' => 'Lab report number', 'field_type' => 'text'],
            ],
            'settings' => [
                'units' => ['kg', 'g', 'litre', 'ml', 'packet', 'piece'],
                'requires_expiry' => true,
                'sample' => [
                    'machine_groups' => ['MIX' => 'Mixing Machines', 'BAKE' => 'Baking Ovens', 'PACK' => 'Packing Machines'],
                    'machine_types' => ['FT-001' => ['Dough Mixer', 'MIX'], 'FT-002' => ['Tunnel Oven', 'BAKE'], 'FT-003' => ['Biscuit Packing Machine', 'PACK']],
                    'machines' => ['MIX-01' => ['Dough Mixer 1', 'FT-001', 200], 'OVEN-01' => ['Tunnel Oven 1', 'FT-002', 600], 'PACK-01' => ['Packing Line 1', 'FT-003', 900]],
                    'processes' => [
                        'FD-001' => ['name' => 'Mixing', 'description' => 'Mix flour, sugar and oil to a dough.', 'setup' => '15', 'run' => '0', 'is_batch' => true, 'batch' => '45', 'types' => ['FT-001']],
                        'FD-002' => ['name' => 'Baking', 'description' => 'Bake the shaped dough.', 'setup' => '30', 'run' => '0.1', 'types' => ['FT-002']],
                        'FD-003' => ['name' => 'Packing', 'description' => 'Fill, weigh and seal the packets.', 'setup' => '15', 'run' => '0.0667', 'inspection' => true, 'types' => ['FT-003']],
                    ],
                    'defects' => ['FD-WGT' => ['Wrong Weight', 'FD-003'], 'FD-MOI' => ['Moisture Out of Limits', 'FD-002'], 'FD-BRN' => ['Burnt Biscuits', 'FD-002'], 'FD-SEA' => ['Open Seal', 'FD-003']],
                    'materials' => ['FLOUR' => ['Flour', 'kg'], 'SUGAR' => ['Sugar', 'kg'], 'OIL' => ['Oil', 'litre']],
                    'product' => ['code' => 'BIS-200', 'name' => 'Biscuit', 'unit' => 'packet'],
                    'bom' => [
                        'base_quantity' => '100', 'steps' => ['FD-001' => 'MIX', 'FD-002' => 'BAKE', 'FD-003' => 'PACK'],
                        'materials' => [['FLOUR', '14', '2', 10], ['SUGAR', '5', '2', 10], ['OIL', '2', '0', 10]],
                        'custom_values' => ['allergens' => 'Wheat (gluten)', 'shelf_life_days' => '180'],
                    ],
                    'inspection_plan' => ['code' => 'QP-BIS-FINAL', 'items' => [$this->measured('Weight', 'g', '195', '205'), $this->measured('Moisture', '%', '1', '5')]],
                    'batches' => [['FLOUR', 'FL-0101', '100', 120], ['FLOUR', 'FL-0102', '80', 150], ['SUGAR', 'SU-0101', '80', 365], ['OIL', 'OL-0101', '40', 240]],
                    'order' => ['customer_name' => 'Daily Mart', 'customer_order_number' => 'FD-1001', 'order_quantity' => '1000', 'extra_quantity' => '50', 'custom_values' => ['pack_size' => '200 g']],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function pharma(): array
    {
        return [
            'description' => 'Tablets in strips, with raw material batches and expiry dates.',
            'labels' => $this->labels('BOM (Formula)', 'BOMs (Formulas)', 'Work Order (Batch Order)', 'Work Orders (Batch Orders)'),
            'custom_fields' => [
                ['module' => 'bom', 'field_name' => 'strength', 'field_label' => 'Strength', 'field_type' => 'text'],
                ['module' => 'bom', 'field_name' => 'grade', 'field_label' => 'Grade', 'field_type' => 'select', 'options' => ['IP', 'BP', 'USP']],
                ['module' => 'quality', 'field_name' => 'lab_reference', 'field_label' => 'Lab report number', 'field_type' => 'text'],
            ],
            'settings' => [
                'units' => ['kg', 'g', 'litre', 'ml', 'strip', 'piece'],
                'requires_expiry' => true,
                'sample' => [
                    'machine_groups' => ['MIX' => 'Mixing Machines', 'PRESS' => 'Tablet Presses', 'PACK' => 'Strip Packing Machines'],
                    'machine_types' => ['PH-T01' => ['Powder Blender', 'MIX'], 'PH-T02' => ['Rotary Tablet Press', 'PRESS'], 'PH-T03' => ['Strip Packing Machine', 'PACK']],
                    'machines' => ['BLEND-01' => ['Powder Blender 1', 'PH-T01', 50], 'PRESS-01' => ['Tablet Press 1', 'PH-T02', 1200], 'STRIP-01' => ['Strip Line 1', 'PH-T03', 1000]],
                    'processes' => [
                        'PH-001' => ['name' => 'Mixing', 'description' => 'Blend the active ingredient with the powder.', 'setup' => '30', 'run' => '0', 'is_batch' => true, 'batch' => '60', 'types' => ['PH-T01']],
                        'PH-002' => ['name' => 'Compression', 'description' => 'Press the blend into tablets.', 'setup' => '30', 'run' => '0.05', 'types' => ['PH-T02']],
                        'PH-003' => ['name' => 'Packing', 'description' => 'Pack ten tablets in each strip.', 'setup' => '20', 'run' => '0.06', 'inspection' => true, 'types' => ['PH-T03']],
                    ],
                    'defects' => ['PH-WGT' => ['Wrong Tablet Weight', 'PH-002'], 'PH-HRD' => ['Wrong Hardness', 'PH-002'], 'PH-BRK' => ['Broken Tablet', 'PH-002'], 'PH-SEA' => ['Open Strip', 'PH-003']],
                    'materials' => ['API-01' => ['Active Ingredient', 'kg'], 'PWD-01' => ['Powder', 'kg']],
                    'product' => ['code' => 'TAB-500', 'name' => 'Tablet', 'unit' => 'strip'],
                    'bom' => [
                        'base_quantity' => '1000', 'steps' => ['PH-001' => 'MIX', 'PH-002' => 'PRESS', 'PH-003' => 'PACK'],
                        'materials' => [['API-01', '2.5', '0', 10], ['PWD-01', '2.5', '1', 10]],
                        'custom_values' => ['strength' => '250 mg', 'grade' => 'IP'],
                    ],
                    'inspection_plan' => ['code' => 'QP-TAB-FINAL', 'items' => [$this->measured('Weight', 'mg', '490', '510'), $this->measured('Hardness', 'N', '40', '80')]],
                    'batches' => [['API-01', 'AI-0101', '3', 365], ['API-01', 'AI-0102', '3', 540], ['PWD-01', 'PW-0101', '10', 365]],
                    'order' => ['customer_name' => 'City Medical Stores', 'customer_order_number' => 'PH-1001', 'order_quantity' => '2000', 'extra_quantity' => '50'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function plastic(): array
    {
        return [
            'description' => 'Moulded plastic parts.',
            'labels' => $this->labels('BOM', 'BOMs', 'Work Order', 'Work Orders'),
            'custom_fields' => [
                ['module' => 'bom', 'field_name' => 'size', 'field_label' => 'Size', 'field_type' => 'text'],
                ['module' => 'work_order', 'field_name' => 'colour', 'field_label' => 'Colour', 'field_type' => 'select', 'options' => ['White', 'Blue', 'Red', 'Green']],
            ],
            'settings' => [
                'units' => ['piece', 'kg', 'g', 'mm'],
                'requires_expiry' => false,
                'sample' => [
                    'machine_groups' => ['MOULD' => 'Moulding Machines', 'TRIM' => 'Trimming Machines', 'PACK' => 'Packing Equipment'],
                    'machine_types' => ['PL-T01' => ['Injection Moulding Machine', 'MOULD'], 'PL-T02' => ['Trimming Machine', 'TRIM'], 'PL-T03' => ['Packing Workstation', 'PACK']],
                    'machines' => ['INJ-01' => ['Injection Moulder 1', 'PL-T01', 1200], 'TRIM-01' => ['Trimmer 1', 'PL-T02', 1500], 'PACK-01' => ['Packing Table 1', 'PL-T03', 2000]],
                    'processes' => [
                        'PL-001' => ['name' => 'Moulding', 'description' => 'Melt the granules and mould the caps.', 'setup' => '45', 'run' => '0.05', 'types' => ['PL-T01']],
                        'PL-002' => ['name' => 'Trimming', 'description' => 'Remove flash and gates.', 'setup' => '10', 'run' => '0.04', 'types' => ['PL-T02']],
                        'PL-003' => ['name' => 'Packing', 'description' => 'Count and pack the caps.', 'setup' => '10', 'run' => '0.03', 'inspection' => true, 'types' => ['PL-T03']],
                    ],
                    'defects' => ['PL-SIZ' => ['Wrong Size', 'PL-001'], 'PL-COL' => ['Wrong Colour', 'PL-001'], 'PL-SHT' => ['Short Shot', 'PL-001'], 'PL-FLS' => ['Flash Not Removed', 'PL-002']],
                    'materials' => ['GRAN-01' => ['Plastic Granules', 'kg']],
                    'product' => ['code' => 'CAP-28', 'name' => 'Bottle Cap', 'unit' => 'piece'],
                    'bom' => ['base_quantity' => '1000', 'steps' => ['PL-001' => 'MOULD', 'PL-002' => 'TRIM', 'PL-003' => 'PACK'], 'materials' => [['GRAN-01', '2.5', '2', 10]], 'custom_values' => ['size' => '28 mm']],
                    'inspection_plan' => ['code' => 'QP-CAP-FINAL', 'items' => [$this->measured('Size', 'mm', '27.8', '28.2'), $this->yesNo('Colour')]],
                    'batches' => [['GRAN-01', 'GR-0101', '10'], ['GRAN-01', 'GR-0102', '10']],
                    'order' => ['customer_name' => 'Fresh Beverages', 'customer_order_number' => 'PL-1001', 'order_quantity' => '5000', 'extra_quantity' => '100', 'custom_values' => ['colour' => 'Blue']],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function textile(): array
    {
        return [
            'description' => 'Garments made from fabric and thread.',
            'labels' => $this->labels('BOM', 'BOMs', 'Work Order', 'Work Orders'),
            'custom_fields' => [
                ['module' => 'work_order', 'field_name' => 'size', 'field_label' => 'Size', 'field_type' => 'select', 'options' => ['S', 'M', 'L', 'XL']],
                ['module' => 'work_order', 'field_name' => 'colour', 'field_label' => 'Colour', 'field_type' => 'text'],
            ],
            'settings' => [
                'units' => ['piece', 'm', 'cm', 'kg', 'g'],
                'requires_expiry' => false,
                'sample' => [
                    'machine_groups' => ['CUT' => 'Fabric Cutting Machines', 'STITCH' => 'Stitching Machines', 'PACK' => 'Packing Equipment'],
                    'machine_types' => ['TX-T01' => ['Straight Knife Cutter', 'CUT'], 'TX-T02' => ['Overlock Stitching Machine', 'STITCH'], 'TX-T03' => ['Folding and Packing Table', 'PACK']],
                    'machines' => ['KNIFE-01' => ['Fabric Cutter 1', 'TX-T01', 120], 'SEW-01' => ['Overlock Line 1', 'TX-T02', 60], 'PACK-01' => ['Packing Table 1', 'TX-T03', 120]],
                    'processes' => [
                        'TX-001' => ['name' => 'Cutting', 'description' => 'Cut the fabric to the pattern.', 'setup' => '20', 'run' => '0.5', 'types' => ['TX-T01']],
                        'TX-002' => ['name' => 'Stitching', 'description' => 'Stitch the panels and hems.', 'setup' => '15', 'run' => '1', 'types' => ['TX-T02']],
                        'TX-003' => ['name' => 'Packing', 'description' => 'Press, fold and pack.', 'setup' => '10', 'run' => '0.5', 'inspection' => true, 'types' => ['TX-T03']],
                    ],
                    'defects' => ['TX-MSR' => ['Wrong Measurements', 'TX-001'], 'TX-STI' => ['Broken Stitch', 'TX-002'], 'TX-STN' => ['Stain', null]],
                    'materials' => ['FAB-01' => ['Fabric', 'm'], 'THR-01' => ['Thread', 'm']],
                    'product' => ['code' => 'TSH-01', 'name' => 'T-shirt', 'unit' => 'piece'],
                    'bom' => ['base_quantity' => '1', 'steps' => ['TX-001' => 'CUT', 'TX-002' => 'STITCH', 'TX-003' => 'PACK'], 'materials' => [['FAB-01', '1.4', '5', 10], ['THR-01', '120', '2', 20]]],
                    'inspection_plan' => ['code' => 'QP-TSH-FINAL', 'items' => [$this->measured('Measurements (chest width)', 'cm', '50', '52'), $this->yesNo('Stitching')]],
                    'batches' => [['FAB-01', 'FB-0101', '250'], ['FAB-01', 'FB-0102', '250'], ['THR-01', 'TH-0101', '50000']],
                    'order' => ['customer_name' => 'Trend Fashion', 'customer_order_number' => 'TX-1001', 'order_quantity' => '300', 'extra_quantity' => '10', 'custom_values' => ['size' => 'M', 'colour' => 'Black']],
                ],
            ],
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function labels(string $bom, string $boms, string $workOrder, string $workOrders): array
    {
        return [
            'bom' => ['BOM' => $bom, 'BOMs' => $boms, 'BOM Management' => $bom === 'BOM' ? 'BOM Management' : str_replace('BOM ', 'BOM Management ', $bom), 'Bill of Materials' => $bom === 'BOM' ? 'Bill of Materials' : $bom, 'Bills of Materials' => $boms === 'BOMs' ? 'Bills of Materials' : $boms],
            'work_order' => ['Work Order' => $workOrder, 'Work Orders' => $workOrders],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function measured(string $parameter, string $unit, string $minimum, string $maximum): array
    {
        return ['parameter' => $parameter, 'type' => 'measured', 'unit' => $unit, 'minimum' => $minimum, 'maximum' => $maximum, 'sample_size' => 5];
    }

    /**
     * @return array<string, mixed>
     */
    private function yesNo(string $parameter): array
    {
        return ['parameter' => $parameter, 'type' => 'yes_no', 'unit' => null, 'minimum' => null, 'maximum' => null, 'sample_size' => 5];
    }
}
