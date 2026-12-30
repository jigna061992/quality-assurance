<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\MachineType;
use App\Models\Process;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Process>
 */
class ProcessFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('P-#####'),
            'name' => fake()->words(2, true),
            'default_setup_minutes' => '10',
            'default_run_minutes_per_piece' => '0.5',
            'is_batch_process' => false,
            'inspection_required' => false,
            'status' => RecordStatus::Active,
        ];
    }

    public function withMachineType(): static
    {
        return $this->has(MachineType::factory(), 'machineTypes');
    }

    public function batch(): static
    {
        return $this->state(['is_batch_process' => true, 'default_run_minutes_per_piece' => '0']);
    }

    public function inactive(): static
    {
        return $this->state(['status' => RecordStatus::Inactive]);
    }
}
