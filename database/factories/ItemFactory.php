<?php

namespace Database\Factories;

use App\Enums\ItemType;
use App\Enums\RecordStatus;
use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Item>
 */
class ItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('RM-#####'),
            'name' => fake()->words(2, true),
            'type' => ItemType::Material,
            'unit' => 'kg',
            'status' => RecordStatus::Active,
        ];
    }

    public function product(): static
    {
        return $this->state(fn (): array => [
            'code' => fake()->unique()->bothify('FG-#####'),
            'type' => ItemType::Product,
            'unit' => 'piece',
        ]);
    }

    public function inactive(): static
    {
        return $this->state(['status' => RecordStatus::Inactive]);
    }
}
