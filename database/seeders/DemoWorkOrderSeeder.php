<?php

namespace Database\Seeders;

use App\Models\Defect;
use App\Models\Item;
use App\Models\MaterialBatch;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\BOMVersionService;
use App\Services\MaterialStockService;
use App\Services\WorkOrders\WorkOrderService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Starting point of the Steel Bracket demo: a draft order for 500 + 25 pieces, 150 kg of accepted
 * steel and a second batch of 60 kg that quality control still has to accept. It uses the existing
 * SB-10 and RM-001, adds only what is missing, and does nothing outside local and testing.
 */
class DemoWorkOrderSeeder extends Seeder
{
    public function run(BOMVersionService $versions, MaterialStockService $stock, WorkOrderService $workOrders): void
    {
        if (! app()->environment('local', 'testing') || WorkOrder::where('customer_order_number', 'PO-1001')->exists()) {
            return;
        }

        if (Defect::doesntExist()) {
            $this->call(DefectSeeder::class);
        }

        $user = User::where('email', 'production.manager@example.test')->firstOrFail();
        $product = Item::where('code', 'SB-10')->firstOrFail();

        if ($product->activeBom === null) {
            (new DemoBomSeeder)->createActiveBom($product, $versions);
        }

        foreach (['RM-0228' => ['150', 'accepted'], 'RM-0231' => ['60', 'pending']] as $batchNumber => [$quantity, $status]) {
            if (MaterialBatch::where('batch_number', $batchNumber)->doesntExist()) {
                $stock->receive(Item::where('code', 'RM-001')->firstOrFail(), [
                    'submission_key' => (string) Str::uuid(),
                    'batch_number' => $batchNumber,
                    'received_quantity' => $quantity,
                    'received_date' => today()->toDateString(),
                    'quality_status' => $status,
                    'notes' => 'Demo stock.',
                ], $user);
            }
        }

        $workOrders->create([
            'order_type' => 'customer',
            'customer_name' => 'ABC Industries',
            'customer_order_number' => 'PO-1001',
            'product_id' => $product->id,
            'order_quantity' => '500',
            'extra_quantity' => '25',
            'start_date' => today()->toDateString(),
            'due_date' => today()->addWeeks(2)->toDateString(),
            'priority' => 'normal',
        ], $user);
    }
}
