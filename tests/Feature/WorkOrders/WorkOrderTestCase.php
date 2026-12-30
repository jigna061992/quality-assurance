<?php

namespace Tests\Feature\WorkOrders;

use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Defect;
use App\Models\FinishedLot;
use App\Models\InspectionPlan;
use App\Models\InspectionPlanItem;
use App\Models\Item;
use App\Models\MaterialBatch;
use App\Models\RoutingStep;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderStep;
use App\Services\InspectionPlanService;
use App\Services\MaterialStockService;
use App\Support\Decimal;
use Database\Seeders\DefectSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * SB-10 with 0.4 kg steel per piece and the steps Cutting, Bending and Welding.
 */
abstract class WorkOrderTestCase extends TestCase
{
    use LazilyRefreshDatabase;

    protected Bom $bom;

    protected Item $steel;

    /** @var array<string, User> */
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DefectSeeder::class);
        $this->steel = Item::factory()->create(['code' => 'RM-001', 'name' => 'Steel']);
        $this->bom = Bom::factory()->active()->for(Item::factory()->product()->create(['code' => 'SB-10', 'name' => 'Steel Bracket']), 'product')->create();
        $steps = collect([10 => 'Cutting', 20 => 'Bending', 30 => 'Welding'])
            ->map(fn (string $name, int $number): RoutingStep => RoutingStep::factory()->for($this->bom)->create(['step_number' => $number, 'process_name' => $name]));
        BomItem::factory()->for($this->bom)->for($this->steel)->create(['routing_step_id' => $steps[10]->id]);
        app(InspectionPlanService::class)->save(new InspectionPlan, ['code' => 'QP-1', 'name' => 'Final inspection', 'item_id' => $this->bom->product_id, 'status' => 'active', 'items' => [
            ['parameter' => 'Length', 'type' => 'measured', 'unit' => 'mm', 'minimum' => '95', 'maximum' => '105', 'sample_size' => 3],
            ['parameter' => 'Weld Quality', 'type' => 'yes_no', 'sample_size' => 1],
        ]], $this->user('Quality Manager'));
    }

    protected function as(string $role): static
    {
        return $this->actingAs($this->users[$role] ??= $this->userWithRole($role));
    }

    protected function user(string $role): User
    {
        return $this->users[$role] ??= $this->userWithRole($role);
    }

    protected function batch(string $number, string $quantity, ?Item $item = null): MaterialBatch
    {
        return app(MaterialStockService::class)->receive($item ?? $this->steel, [
            'submission_key' => (string) Str::uuid(), 'batch_number' => $number, 'received_quantity' => $quantity,
            'received_date' => today()->toDateString(), 'quality_status' => 'accepted',
        ], $this->user('Production Manager'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function orderInput(array $overrides = []): array
    {
        return [
            'order_type' => 'customer', 'customer_name' => 'ABC Industries', 'customer_order_number' => 'PO-1001', 'product_id' => $this->bom->product_id,
            'order_quantity' => '500', 'extra_quantity' => '25', 'start_date' => today()->toDateString(), 'due_date' => today()->addWeek()->toDateString(), 'priority' => 'normal', ...$overrides,
        ];
    }

    protected function draft(string $quantity = '525'): WorkOrder
    {
        $this->as('Production Manager')->post('/work-orders', $this->orderInput(['order_quantity' => $quantity, 'extra_quantity' => '0']))->assertSessionHasNoErrors();

        return WorkOrder::latest('id')->first();
    }

    protected function released(string $quantity = '525'): WorkOrder
    {
        $order = $this->draft($quantity);
        $this->release($order, 'Second delivery is on its way.')->assertSessionHasNoErrors();

        return $order->refresh();
    }

    protected function release(WorkOrder $order, ?string $reason = null): TestResponse
    {
        return $this->as('Production Manager')->post("/work-orders/{$order->id}/release", ['bom_id' => $this->bom->id, 'shortage_reason' => $reason]);
    }

    protected function changeStatus(WorkOrder $order, string $status, ?string $reason = null): TestResponse
    {
        return $this->as('Production Manager')->patch("/work-orders/{$order->id}/status", ['status' => $status, 'reason' => $reason]);
    }

    /**
     * @param  array<int, string>  $quantities  Batch id => quantity.
     * @param  array<string, mixed>  $overrides
     */
    protected function issue(WorkOrder $order, array $quantities, ?Item $item = null, array $overrides = []): TestResponse
    {
        $item ??= $this->steel;

        return $this->as('Supervisor')->post("/work-orders/{$order->id}/materials/{$item->id}/issue", [
            'submission_key' => (string) Str::uuid(), 'entry_date' => today()->toDateString(), 'quantities' => $quantities, ...$overrides,
        ]);
    }

    protected function returnMaterial(WorkOrder $order, MaterialBatch $batch, string $quantity): TestResponse
    {
        return $this->as('Supervisor')->post("/work-orders/{$order->id}/materials/{$batch->id}/return", ['submission_key' => (string) Str::uuid(), 'entry_date' => today()->toDateString(), 'quantity' => $quantity]);
    }

    protected function step(WorkOrder $order, string $process): WorkOrderStep
    {
        return $order->steps()->where('process_name', $process)->sole();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function progress(WorkOrder $order, string $process, string $accepted, array $overrides = []): TestResponse
    {
        return $this->as('Supervisor')->post("/work-orders/progress/{$this->step($order, $process)->id}", [
            'submission_key' => (string) Str::uuid(), 'operator_id' => $this->user('Operator')->id, 'started_at' => now()->subHour()->format('Y-m-d\TH:i'), 'ended_at' => now()->format('Y-m-d\TH:i'),
            'accepted_quantity' => $accepted, ...$overrides,
        ]);
    }

    /**
     * All samples pass unless the overrides say otherwise.
     *
     * @param  array<string, mixed>  $overrides
     * @param  string|null  $uri  Of another form with the same fields.
     */
    protected function inspect(FinishedLot $lot, string $accepted, string $rejected = '0', array $overrides = [], ?string $uri = null): TestResponse
    {
        $plan = InspectionPlan::active()->with('items')->where('item_id', $lot->item_id)->first();

        return $this->as('Inspector')->post($uri ?? "/quality/lots/{$lot->id}/inspect", [
            'submission_key' => (string) Str::uuid(), 'inspection_plan_id' => $plan?->id, 'inspected_at' => now()->format('Y-m-d\TH:i'),
            'results' => $plan?->items->mapWithKeys(fn (InspectionPlanItem $item): array => [$item->id => array_fill(0, $item->sample_size, $item->isMeasured() ? '100' : '1')])->all(), 'accepted_quantity' => $accepted, 'rejected_quantity' => $rejected,
            'defects' => $rejected === '0' ? [] : [['defect_id' => Defect::value('id'), 'quantity' => $rejected, 'reason' => 'Porous weld']], ...$overrides,
        ]);
    }

    protected function lot(WorkOrder $order, string $number): FinishedLot
    {
        return $order->lots()->where('lot_number', $number)->sole();
    }

    protected function usable(Item $item): string
    {
        return Decimal::trim(Item::withStockLevels()->findOrFail($item->id)->stock_usable);
    }
}
