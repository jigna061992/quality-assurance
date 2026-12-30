<?php

namespace Database\Factories;

use App\Enums\BomStatus;
use App\Models\Bom;
use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Bom>
 */
class BomFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Item::factory()->product(),
            'version' => 1,
            'status' => BomStatus::Draft,
            'base_quantity' => '1',
            'unit' => 'piece',
            'effective_date' => '2026-01-01',
        ];
    }

    public function active(): static
    {
        return $this->state(['status' => BomStatus::Active]);
    }

    public function inactive(): static
    {
        return $this->state(['status' => BomStatus::Inactive]);
    }
}
