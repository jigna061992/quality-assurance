<?php

namespace Database\Factories;

use App\Models\Bom;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Draft orders. Use WorkOrderService to release them, because a release copies the BOM.
 *
 * @extends Factory<WorkOrder>
 */
class WorkOrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_type' => 'customer',
            'customer_name' => 'ABC Industries',
            'customer_order_number' => fake()->unique()->bothify('PO-####'),
            'bom_id' => Bom::factory()->active(),
            'product_id' => fn (array $attributes): int => Bom::findOrFail($attributes['bom_id'])->product_id,
            'order_quantity' => '500',
            'extra_quantity' => '25',
            'planned_quantity' => '525',
            'unit' => 'piece',
            'start_date' => today(),
            'due_date' => today()->addWeek(),
            'priority' => 'normal',
        ];
    }
}
