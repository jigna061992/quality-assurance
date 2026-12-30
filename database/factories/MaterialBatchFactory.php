<?php

namespace Database\Factories;

use App\Enums\BatchStatus;
use App\Models\Item;
use App\Models\MaterialBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Batches without ledger entries. Use MaterialStockService where the ledger matters.
 *
 * @extends Factory<MaterialBatch>
 */
class MaterialBatchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'item_id' => Item::factory(),
            'batch_number' => fake()->unique()->bothify('B-#####'),
            'received_quantity' => '100',
            'available_quantity' => fn (array $attributes): string => $attributes['received_quantity'],
            'received_date' => today()->subDays(10),
            'quality_status' => BatchStatus::Accepted,
        ];
    }
}
