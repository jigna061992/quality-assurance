<?php

namespace Database\Factories;

use App\Enums\MachineAvailability;
use App\Enums\RecordStatus;
use App\Models\Machine;
use App\Models\MachineType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Machine>
 */
class MachineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'machine_type_id' => MachineType::factory(),
            'code' => fake()->unique()->bothify('M-#####'),
            'name' => fake()->words(2, true),
            'availability' => MachineAvailability::Available,
            'status' => RecordStatus::Active,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['status' => RecordStatus::Inactive]);
    }
}
