<?php

namespace Database\Factories;

use App\Models\Bom;
use App\Models\MachineGroup;
use App\Models\Process;
use App\Models\RoutingStep;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoutingStep>
 */
class RoutingStepFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bom_id' => Bom::factory(),
            'step_number' => 1,
            'process_id' => Process::factory()->withMachineType(),
            'process_name' => 'Cutting',
            'machine_group_id' => fn (array $attributes) => Process::find($attributes['process_id'])->machineTypes()->value('machine_group_id'),
            'setup_minutes' => '10',
            'run_minutes_per_piece' => '0.5',
            'batch_minutes' => '0',
            'inspection_required' => false,
        ];
    }

    /**
     * A free-text step saved before the process master existed.
     */
    public function withoutProcess(): static
    {
        return $this->state(['process_id' => null, 'machine_group_id' => MachineGroup::factory()]);
    }
}
