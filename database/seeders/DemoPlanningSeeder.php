<?php

namespace Database\Seeders;

use App\Enums\CalendarExceptionType;
use App\Models\CalendarException;
use App\Models\Machine;
use App\Models\MachineType;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * What planning needs for the steel bracket: three machines, a shift of 480 working minutes and a
 * holiday. Existing records are kept. Does nothing outside local and testing.
 */
class DemoPlanningSeeder extends Seeder
{
    /** @var array<string, array{0: string, 1: string, 2: int}> Machine code => [name, machine type code, pieces per hour] */
    public const MACHINES = [
        'CNC-01' => ['CNC Cutting', 'MT-001', 100],
        'HP-01' => ['Hydraulic Press', 'MT-013', 80],
        'MIG-01' => ['MIG Welding', 'MT-020', 60],
    ];

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        $userId = User::where('email', 'planner@example.test')->value('id');
        $audit = ['created_by' => $userId, 'updated_by' => $userId];

        foreach (self::MACHINES as $code => [$name, $typeCode, $capacity]) {
            Machine::firstOrCreate(['code' => $code], [
                'name' => $name,
                'machine_type_id' => MachineType::where('code', $typeCode)->valueOrFail('id'),
                'capacity' => $capacity,
                'capacity_unit' => 'Pieces/Hour',
                'availability' => 'available',
                'status' => 'active',
                ...$audit,
            ]);
        }

        if (Shift::doesntExist()) {
            Shift::create(['name' => 'Day shift', 'start_time' => '08:00', 'end_time' => '16:30', 'break_start' => '12:00', 'break_end' => '12:30', 'working_days' => [1, 2, 3, 4, 5, 6], ...$audit]);
        }

        $republicDay = today()->setDate(today()->year, 1, 26);
        $republicDay = $republicDay->isPast() ? $republicDay->addYear() : $republicDay;

        if (CalendarException::holidays()->whereDate('start_at', $republicDay)->doesntExist()) {
            CalendarException::create(['type' => CalendarExceptionType::Holiday, 'name' => 'Republic Day', 'start_at' => $republicDay, 'end_at' => $republicDay->copy()->addDay(), ...$audit]);
        }
    }
}
