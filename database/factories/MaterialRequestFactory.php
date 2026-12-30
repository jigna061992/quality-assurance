<?php

namespace Database\Factories;

use App\Enums\MaterialRequestStatus;
use App\Models\Item;
use App\Models\MaterialRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaterialRequest>
 */
class MaterialRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'item_id' => Item::factory(),
            'required_quantity' => '210',
            'accepted_stock' => '150',
            'shortage_quantity' => '60',
            'required_date' => today()->addWeek(),
            'reason' => fake()->sentence(),
            'status' => MaterialRequestStatus::Pending,
        ];
    }
}
