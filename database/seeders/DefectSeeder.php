<?php

namespace Database\Seeders;

use App\Models\Defect;
use App\Models\Process;
use Illuminate\Database\Seeder;

/**
 * Common defects for the final inspection of the steel bracket. Existing codes are kept as they are.
 */
class DefectSeeder extends Seeder
{
    /** @var array<string, array{0: string, 1: ?string}> Code => [name, process code] */
    public const DEFECTS = [
        'WLD-01' => ['Poor Weld Quality', 'SB-012'],
        'WLD-02' => ['Incomplete Weld', 'SB-012'],
        'DIM-01' => ['Incorrect Length', 'SB-002'],
        'DIM-02' => ['Incorrect Bend Angle', 'SB-008'],
        'SUR-01' => ['Surface Damage', null],
    ];

    /** Codes of the first version of this seeder. @var array<string, array{0: string, 1: string}> Old code => [old name, new code] */
    private const RENAMED = [
        'DEF-001' => ['Length out of tolerance', 'DIM-01'],
        'DEF-002' => ['Bend angle out of tolerance', 'DIM-02'],
        'DEF-003' => ['Weld defect', 'WLD-01'],
        'DEF-004' => ['Surface damage', 'SUR-01'],
    ];

    public function run(): void
    {
        $this->renameFirstVersion();

        foreach (self::DEFECTS as $code => [$name, $processCode]) {
            Defect::firstOrCreate(['code' => $code], ['name' => $name, 'process_id' => $this->processId($processCode)]);
        }
    }

    /**
     * Instead of listing the same defect twice. Records that were used or edited stay as they are.
     */
    private function renameFirstVersion(): void
    {
        foreach (self::RENAMED as $oldCode => [$oldName, $code]) {
            $defect = Defect::where(['code' => $oldCode, 'name' => $oldName])->whereDoesntHave('rejections')->first();

            if ($defect !== null && Defect::where('code', $code)->doesntExist()) {
                [$name, $processCode] = self::DEFECTS[$code];
                $defect->update(['code' => $code, 'name' => $name, 'process_id' => $this->processId($processCode)]);
            }
        }
    }

    private function processId(?string $code): ?int
    {
        return $code === null ? null : Process::where('code', $code)->value('id');
    }
}
