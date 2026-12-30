<?php

namespace Database\Factories;

use App\Enums\MachineAvailability;
use App\Enums\RecordStatus;
use App\Models\MachineGroup;
use App\Models\MachineType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MachineType>
 */
class MachineTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'machine_group_id' => MachineGroup::factory(),
            'code' => fake()->unique()->bothify('T-#####'),
            'name' => fake()->words(2, true),
            'default_availability' => MachineAvailability::Available,
            'status' => RecordStatus::Active,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['status' => RecordStatus::Inactive]);
    }
}
