<?php

namespace Database\Factories;

use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BomItem>
 */
class BomItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bom_id' => Bom::factory(),
            'item_id' => Item::factory(),
            'quantity' => '0.4',
            'unit' => 'kg',
            'wastage_percent' => '0',
        ];
    }
}
