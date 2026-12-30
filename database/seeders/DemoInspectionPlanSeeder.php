<?php

namespace Database\Seeders;

use App\Models\InspectionPlan;
use App\Models\Item;
use App\Models\User;
use App\Services\InspectionPlanService;
use Illuminate\Database\Seeder;

/**
 * Final inspection plan for the steel bracket with sample limits, which are no manufacturing
 * standard. Keeps an existing plan of the product. Does nothing outside local and testing.
 */
class DemoInspectionPlanSeeder extends Seeder
{
    public function run(InspectionPlanService $plans): void
    {
        $product = Item::where('code', 'SB-10')->first();
        $user = User::where('email', 'quality.manager@example.test')->first();

        if (! app()->environment('local', 'testing') || $product === null || $user === null || InspectionPlan::where('item_id', $product->id)->exists()) {
            return;
        }

        $plans->save(new InspectionPlan(['created_by' => $user->id]), [
            'code' => 'QP-SB10-FINAL',
            'name' => 'Steel Bracket final inspection',
            'item_id' => $product->id,
            'description' => 'Sample limits for the demo.',
            'status' => 'active',
            'items' => [
                ['parameter' => 'Length', 'type' => 'measured', 'unit' => 'mm', 'minimum' => '95', 'maximum' => '105', 'sample_size' => 5],
                ['parameter' => 'Weld Quality', 'type' => 'yes_no', 'unit' => null, 'minimum' => null, 'maximum' => null, 'sample_size' => 5],
            ],
        ], $user);
    }
}
