<?php

namespace Database\Seeders;

use App\Enums\ItemType;
use App\Models\Item;
use Illuminate\Database\Seeder;

/**
 * Sample items. Existing records with the same code are left unchanged.
 */
class DemoMasterDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        $items = [
            ['code' => 'SB-10', 'name' => 'Steel Bracket', 'type' => ItemType::Product, 'unit' => 'piece'],
            ['code' => 'RM-001', 'name' => 'Steel', 'type' => ItemType::Material, 'unit' => 'kg'],
            ['code' => 'RM-002', 'name' => 'Bolt', 'type' => ItemType::Material, 'unit' => 'piece'],
        ];

        foreach ($items as $item) {
            Item::firstOrCreate(['code' => $item['code']], $item);
        }
    }
}
