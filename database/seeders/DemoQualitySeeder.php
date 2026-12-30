<?php

namespace Database\Seeders;

use App\Models\Item;
use App\Models\Machine;
use App\Models\MaterialBatch;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderStep;
use App\Services\MaterialStockService;
use App\Services\WorkOrders\ProductionEntryService;
use App\Services\WorkOrders\WorkOrderMaterialService;
use App\Services\WorkOrders\WorkOrderService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * A separate order for 525 steel brackets that is fully produced from two steel batches, so that
 * FG-A (375) and FG-B (150) wait for their final inspection. Everything goes through the normal
 * services. Existing orders are not touched. Does nothing outside local and testing.
 */
class DemoQualitySeeder extends Seeder
{
    private const ORDER_NUMBER = 'QC-DEMO';

    private const PIECES = '525';

    public function run(WorkOrderService $workOrders, MaterialStockService $stock, WorkOrderMaterialService $materials, ProductionEntryService $entries): void
    {
        if (! app()->environment('local', 'testing') || WorkOrder::where('customer_order_number', self::ORDER_NUMBER)->exists()) {
            return;
        }

        $this->call([DefectSeeder::class, DemoPlanningSeeder::class, DemoInspectionPlanSeeder::class]);

        $manager = User::where('email', 'production.manager@example.test')->firstOrFail();
        $operator = User::where('email', 'operator@example.test')->firstOrFail();
        $product = Item::where('code', 'SB-10')->firstOrFail();
        $steel = Item::where('code', 'RM-001')->firstOrFail();

        if ($product->activeBom === null) {
            $this->command?->warn('SB-10 has no active BOM. Activate one first.');

            return;
        }

        $order = $workOrders->create([
            'order_type' => 'customer', 'customer_name' => 'Quality demo', 'customer_order_number' => self::ORDER_NUMBER, 'product_id' => $product->id,
            'order_quantity' => '500', 'extra_quantity' => '25', 'start_date' => today()->toDateString(), 'due_date' => today()->addWeek()->toDateString(), 'priority' => 'normal',
        ], $manager);
        $workOrders->release($order, $product->activeBom->id, 'Quality demo', $manager);

        foreach (['QC-RM-0228' => '150', 'QC-RM-0231' => '60'] as $number => $quantity) {
            $batch = MaterialBatch::where('batch_number', $number)->first() ?? $stock->receive($steel, [
                'submission_key' => (string) Str::uuid(), 'batch_number' => $number, 'received_quantity' => $quantity,
                'received_date' => today()->toDateString(), 'quality_status' => 'accepted', 'notes' => 'Quality demo.',
            ], $manager);
            $materials->issue($order, $steel, [$batch->id => $quantity], ['submission_key' => (string) Str::uuid(), 'entry_date' => today()->toDateString()], $manager);
        }

        $machines = Machine::with('machineType')->whereIn('code', array_keys(DemoPlanningSeeder::MACHINES))->get();
        $order->steps()->get()->each(fn (WorkOrderStep $step) => $entries->record($step->setRelation('workOrder', $order), [
            'submission_key' => (string) Str::uuid(),
            'operator_id' => $operator->id,
            'machine_id' => $machines->first($step->accepts(...))?->id,
            'started_at' => now()->subHour(),
            'ended_at' => now(),
            'accepted_quantity' => self::PIECES,
            'rework_quantity' => '0',
            'rejected_quantity' => '0',
        ], $manager));
    }
}
