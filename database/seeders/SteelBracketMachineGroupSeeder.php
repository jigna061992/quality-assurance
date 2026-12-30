<?php

namespace Database\Seeders;

use App\Models\MachineGroup;
use Illuminate\Database\Seeder;

/**
 * Safe to run more than once: existing groups are kept as they are.
 */
class SteelBracketMachineGroupSeeder extends Seeder
{
    /** @var array<string, string> */
    public const GROUPS = [
        'CUT' => 'Cutting Machines',
        'PUNCH' => 'Punching Machines',
        'DRILL' => 'Drilling Machines',
        'DEBURR' => 'Deburring Machines',
        'BEND' => 'Bending Machines',
        'FORM' => 'Forming Machines',
        'TAP' => 'Tapping Machines',
        'WELD' => 'Welding Machines',
        'GRIND' => 'Grinding and Finishing Machines',
        'SURF' => 'Surface Treatment Machines',
        'COAT' => 'Coating Machines',
        'HEAT' => 'Heat Treatment Machines',
        'ASSY' => 'Assembly Equipment',
        'QC' => 'Quality Inspection Equipment',
        'PACK' => 'Packing Equipment',
    ];

    /** Names given to these groups by the first version of the demo data. */
    private const EARLIER_NAMES = ['CUT' => 'Cutting', 'BEND' => 'Bending', 'WELD' => 'Welding'];

    public function run(): void
    {
        foreach (self::GROUPS as $code => $name) {
            MachineGroup::firstOrCreate(['code' => $code], ['name' => $name]);
        }

        foreach (self::EARLIER_NAMES as $code => $earlierName) {
            MachineGroup::where('code', $code)->where('name', $earlierName)->update(['name' => self::GROUPS[$code]]);
        }
    }
}
