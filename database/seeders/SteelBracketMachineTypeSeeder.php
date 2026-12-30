<?php

namespace Database\Seeders;

use App\Models\MachineGroup;
use App\Models\MachineType;
use Illuminate\Database\Seeder;

/**
 * Catalogue of machine types. Capacities stay empty and no physical machines are created,
 * because both are facts about a real factory. Existing types are kept as they are.
 */
class SteelBracketMachineTypeSeeder extends Seeder
{
    /** @var array<string, array<string, array{0: string, 1: string}>> Group code => type code => [name, description] */
    public const TYPES = [
        'CUT' => [
            'MT-001' => ['CNC Fiber Laser Cutting Machine', 'Cuts sheet and plate profiles with a fiber laser.'],
            'MT-002' => ['Hydraulic Shearing Machine', 'Cuts sheet along straight lines.'],
            'MT-003' => ['CNC Plasma Cutting Machine', 'Cuts conductive plate with a plasma arc.'],
            'MT-004' => ['CNC Waterjet Cutting Machine', 'Cuts without heat using a high-pressure water jet.'],
        ],
        'PUNCH' => [
            'MT-005' => ['CNC Turret Punch Press', 'Punches holes and shapes with programmed turret tools.'],
            'MT-006' => ['Hydraulic Punching Machine', 'Punches single holes or notches hydraulically.'],
        ],
        'DRILL' => [
            'MT-007' => ['Pillar Drilling Machine', 'Drills small and medium parts on a fixed column.'],
            'MT-008' => ['Radial Drilling Machine', 'Drills large parts with a movable radial arm.'],
            'MT-009' => ['CNC Drilling Machine', 'Drills programmed hole patterns.'],
        ],
        'DEBURR' => [
            'MT-010' => ['Automatic Deburring Machine', 'Removes burrs from flat parts in a through-feed.'],
            'MT-011' => ['Belt Grinding Machine', 'Removes burrs and scale with an abrasive belt.'],
            'MT-012' => ['Bench Grinding Machine', 'Removes burrs from small parts by hand.'],
        ],
        'BEND' => [
            'MT-013' => ['Hydraulic Press Brake', 'Bends sheet and plate with hydraulic force.'],
            'MT-014' => ['CNC Press Brake', 'Bends sheet with programmed angles and back gauge.'],
            'MT-015' => ['Manual Bending Machine', 'Bends thin or small parts by hand.'],
        ],
        'FORM' => [
            'MT-016' => ['Hydraulic Forming Press', 'Forms parts in a die with hydraulic force.'],
            'MT-017' => ['Mechanical Power Press', 'Forms or stamps parts with a mechanical stroke.'],
        ],
        'TAP' => [
            'MT-018' => ['Automatic Tapping Machine', 'Cuts internal threads with powered feed and reverse.'],
            'MT-019' => ['Manual Tapping Machine', 'Cuts internal threads with an operator-guided arm.'],
        ],
        'WELD' => [
            'MT-020' => ['MIG/MAG Welding Machine', 'Welds with a continuous wire electrode and shielding gas.'],
            'MT-021' => ['TIG Welding Machine', 'Welds with a tungsten electrode and inert gas.'],
            'MT-022' => ['Resistance Spot Welding Machine', 'Joins overlapping sheets at single spots.'],
            'MT-023' => ['Arc Welding Machine', 'General arc welding power source.'],
            'MT-024' => ['Welding Robot', 'Runs programmed weld paths.'],
        ],
        'GRIND' => [
            'MT-025' => ['Angle Grinder', 'Hand-held grinding of edges and welds.'],
            'MT-026' => ['Bench Grinder', 'Stationary grinding of small parts.'],
            'MT-027' => ['Belt Finishing Machine', 'Finishes surfaces and welds with an abrasive belt.'],
            'MT-028' => ['Surface Grinding Machine', 'Grinds flat surfaces to size.'],
        ],
        'SURF' => [
            'MT-029' => ['Industrial Parts Washing Machine', 'Removes oil and dirt before coating or packing.'],
            'MT-030' => ['Shot Blasting Machine', 'Cleans and roughens surfaces with steel shot.'],
            'MT-031' => ['Sand Blasting Machine', 'Cleans and roughens surfaces with abrasive grit.'],
        ],
        'COAT' => [
            'MT-032' => ['Powder Coating Booth', 'Enclosed booth for applying powder coating.'],
            'MT-033' => ['Electrostatic Spray Gun', 'Applies electrostatically charged powder.'],
            'MT-034' => ['Industrial Spray Painting Booth', 'Ventilated booth for liquid painting.'],
        ],
        'HEAT' => [
            'MT-035' => ['Industrial Curing Oven', 'Cures powder coating or paint in batches.'],
            'MT-036' => ['Heat Treatment Furnace', 'Hardens, tempers or stress-relieves parts in batches.'],
        ],
        'ASSY' => [
            'MT-037' => ['Assembly Workstation', 'Bench for manual assembly.'],
            'MT-038' => ['Hydraulic Assembly Press', 'Presses inserts, pins and bushings into parts.'],
        ],
        'QC' => [
            'MT-039' => ['Digital Vernier Caliper', 'Measures lengths, diameters and depths.'],
            'MT-040' => ['Micrometer', 'Measures thickness and diameter precisely.'],
            'MT-041' => ['Height Gauge', 'Measures heights from a surface plate.'],
            'MT-042' => ['Angle Gauge', 'Measures bend and edge angles.'],
            'MT-043' => ['Coating Thickness Gauge', 'Measures paint or powder coating thickness.'],
            'MT-044' => ['Welding Inspection Equipment', 'Checks weld size, profile and defects.'],
            'MT-045' => ['Surface Roughness Tester', 'Measures surface roughness.'],
        ],
        'PACK' => [
            'MT-046' => ['Industrial Packing Workstation', 'Bench for packing and labelling.'],
            'MT-047' => ['Strapping Machine', 'Secures packs with straps.'],
            'MT-048' => ['Shrink Wrapping Machine', 'Wraps packs in shrink film.'],
        ],
    ];

    public function run(): void
    {
        $groupIds = MachineGroup::pluck('id', 'code');

        foreach (self::TYPES as $groupCode => $types) {
            foreach ($types as $code => [$name, $description]) {
                MachineType::firstOrCreate(['code' => $code], [
                    'machine_group_id' => $groupIds[$groupCode],
                    'name' => $name,
                    'description' => $description,
                ]);
            }
        }
    }
}
