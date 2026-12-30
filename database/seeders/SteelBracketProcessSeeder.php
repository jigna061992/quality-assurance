<?php

namespace Database\Seeders;

use App\Models\Process;
use Illuminate\Database\Seeder;

/**
 * Times are illustrative estimates. Existing processes are kept as they are, so times
 * adjusted by a user survive later runs.
 */
class SteelBracketProcessSeeder extends Seeder
{
    /** @var array<string, array{0: string, 1: string, 2: string, 3: string}> Code => [name, setup minutes, run minutes per piece, description] */
    public const PROCESSES = [
        'SB-001' => ['Raw Material Inspection', '15', '0.50', 'Check incoming material for grade, thickness and damage.'],
        'SB-002' => ['Laser Cutting', '45', '1.00', 'Cut the blank profile from sheet.'],
        'SB-003' => ['Sheet Shearing', '20', '0.50', 'Cut sheet into strips or straight-edged blanks.'],
        'SB-004' => ['CNC Punching', '30', '0.60', 'Punch holes and cut-outs.'],
        'SB-005' => ['Drilling', '20', '0.50', 'Drill holes to size.'],
        'SB-006' => ['Deburring', '15', '0.50', 'Remove burrs left by cutting or drilling.'],
        'SB-007' => ['Edge Chamfering', '15', '0.40', 'Chamfer edges for safety or weld preparation.'],
        'SB-008' => ['Bending', '30', '0.80', 'Bend the blank to the drawing angle.'],
        'SB-009' => ['Forming', '30', '1.00', 'Form the part in a die.'],
        'SB-010' => ['Tapping', '20', '0.50', 'Cut internal threads.'],
        'SB-011' => ['Spot Welding', '25', '0.80', 'Join overlapping sheets at spots.'],
        'SB-012' => ['MIG/MAG Welding', '45', '2.00', 'Join parts with continuous wire welding.'],
        'SB-013' => ['TIG Welding', '30', '2.50', 'Join parts where a fine, clean weld is needed.'],
        'SB-014' => ['Grinding', '15', '1.00', 'Grind welds, edges or surfaces.'],
        'SB-015' => ['Weld Finishing', '20', '0.80', 'Blend and smooth welds.'],
        'SB-016' => ['Surface Cleaning', '20', '0.50', 'Remove oil, dust and residue.'],
        'SB-017' => ['Shot Blasting', '30', '1.00', 'Clean and roughen the surface before coating.'],
        'SB-018' => ['Powder Coating', '45', '2.00', 'Apply powder coating.'],
        'SB-019' => ['Painting', '30', '2.00', 'Apply liquid paint.'],
        'SB-020' => ['Curing', '30', '0.00', 'Cure the coating in an oven. Duration depends on the batch.'],
        'SB-021' => ['Heat Treatment', '45', '0.00', 'Heat-treat parts in a furnace. Duration depends on the batch.'],
        'SB-022' => ['Assembly', '15', '1.00', 'Assemble components and hardware.'],
        'SB-023' => ['Final Dimensional Inspection', '15', '0.50', 'Check finished dimensions against the drawing.'],
        'SB-024' => ['Visual & Weld Inspection', '15', '0.50', 'Check appearance and weld quality.'],
        'SB-025' => ['Packing', '15', '0.50', 'Pack and label finished parts.'],
    ];

    private const BATCH_PROCESSES = ['SB-020', 'SB-021'];

    private const INSPECTION_PROCESSES = ['SB-001', 'SB-023', 'SB-024'];

    public function run(): void
    {
        foreach (self::PROCESSES as $code => [$name, $setupMinutes, $runMinutes, $description]) {
            Process::firstOrCreate(['code' => $code], [
                'name' => $name,
                'description' => $description,
                'default_setup_minutes' => $setupMinutes,
                'default_run_minutes_per_piece' => $runMinutes,
                'is_batch_process' => in_array($code, self::BATCH_PROCESSES, true),
                'inspection_required' => in_array($code, self::INSPECTION_PROCESSES, true),
            ]);
        }
    }
}
