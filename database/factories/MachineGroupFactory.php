<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\MachineGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MachineGroup>
 */
class MachineGroupFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('MG-#####'),
            'name' => fake()->words(2, true),
            'status' => RecordStatus::Active,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['status' => RecordStatus::Inactive]);
    }
}
