<?php

namespace Database\Seeders;

use App\Models\MachineType;
use App\Models\Process;
use Illuminate\Database\Seeder;

/**
 * Links processes to compatible machine types. A process that already has links is skipped,
 * so a link removed by a user does not come back.
 */
class SteelBracketProcessMachineSeeder extends Seeder
{
    /** @var array<string, list<string>> */
    public const COMPATIBLE_TYPES = [
        'SB-001' => ['MT-039', 'MT-040', 'MT-041', 'MT-045'],
        'SB-002' => ['MT-001', 'MT-003', 'MT-004'],
        'SB-003' => ['MT-002'],
        'SB-004' => ['MT-005', 'MT-006'],
        'SB-005' => ['MT-007', 'MT-008', 'MT-009'],
        'SB-006' => ['MT-010', 'MT-011', 'MT-012'],
        'SB-007' => ['MT-010', 'MT-011', 'MT-025'],
        'SB-008' => ['MT-013', 'MT-014', 'MT-015'],
        'SB-009' => ['MT-016', 'MT-017'],
        'SB-010' => ['MT-018', 'MT-019'],
        'SB-011' => ['MT-022'],
        'SB-012' => ['MT-020', 'MT-023', 'MT-024'],
        'SB-013' => ['MT-021', 'MT-024'],
        'SB-014' => ['MT-025', 'MT-026', 'MT-028'],
        'SB-015' => ['MT-025', 'MT-027'],
        'SB-016' => ['MT-029'],
        'SB-017' => ['MT-030', 'MT-031'],
        'SB-018' => ['MT-032', 'MT-033'],
        'SB-019' => ['MT-034'],
        'SB-020' => ['MT-035'],
        'SB-021' => ['MT-036'],
        'SB-022' => ['MT-037', 'MT-038'],
        'SB-023' => ['MT-039', 'MT-040', 'MT-041', 'MT-042', 'MT-043', 'MT-045'],
        'SB-024' => ['MT-043', 'MT-044'],
        'SB-025' => ['MT-046', 'MT-047', 'MT-048'],
    ];

    public function run(): void
    {
        $typeIds = MachineType::pluck('id', 'code');
        $processes = Process::whereIn('code', array_keys(self::COMPATIBLE_TYPES))->doesntHave('machineTypes')->get();

        foreach ($processes as $process) {
            $process->machineTypes()->attach($typeIds->only(self::COMPATIBLE_TYPES[$process->code])->values());
        }
    }
}
