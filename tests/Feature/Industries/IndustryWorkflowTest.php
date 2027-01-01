<?php

namespace Tests\Feature\Industries;

use App\Models\Defect;
use App\Models\FinishedLot;
use App\Models\InspectionPlan;
use App\Models\InspectionPlanItem;
use App\Models\Item;
use App\Models\MaterialBatch;
use App\Models\ScheduleSlot;
use App\Models\WorkOrder;
use App\Support\Decimal;
use App\Support\ProductionFlow;
use App\Support\Terminology;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The sample order of every industry goes through the four modules with the users, pages and rules of
 * the application.
 */
class IndustryWorkflowTest extends IndustryTestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: list<string>, 3: list<string>, 4: list<string>}>
     */
    public static function industries(): array
    {
        return [
            'engineering' => ['engineering', 'Steel Bracket', ['Steel'], ['Laser Cutting', 'Bending', 'MIG/MAG Welding'], ['Length', 'Weld Quality']],
            'food' => ['food', 'Biscuit', ['Flour', 'Sugar', 'Oil'], ['Mixing', 'Baking', 'Packing'], ['Weight', 'Moisture']],
            'pharma' => ['pharma', 'Tablet', ['Active Ingredient', 'Powder'], ['Mixing', 'Compression', 'Packing'], ['Weight', 'Hardness']],
            'plastic' => ['plastic', 'Bottle Cap', ['Plastic Granules'], ['Moulding', 'Trimming', 'Packing'], ['Size', 'Colour']],
            'textile' => ['textile', 'T-shirt', ['Fabric', 'Thread'], ['Cutting', 'Stitching', 'Packing'], ['Measurements (chest width)', 'Stitching']],
        ];
    }

    /**
     * @param  list<string>  $materials
     * @param  list<string>  $processes
     * @param  list<string>  $parameters
     */
    #[DataProvider('industries')]
    public function test_the_sample_order_reaches_stock_through_all_modules(string $slug, string $product, array $materials, array $processes, array $parameters): void
    {
        $this->loadSample($slug);
        $order = $this->in($slug, fn () => WorkOrder::with(['product', 'materials.item', 'steps', 'bom'])->sole());

        $this->assertSame([$product, 'released'], [$order->product->name, $order->status->value]);
        $this->assertSame($materials, $order->materials->map->item->map->name->all());
        $this->assertSame($processes, $order->steps->pluck('process_name')->all());

        $this->asUser($slug, 'Production Manager');
        $this->get("/boms/{$order->bom_id}")->assertOk()->assertSee([...$materials, ...$processes]);
        $this->get("/boms/calculator?bom_id={$order->bom_id}&planned_quantity=100")->assertOk()->assertSee($materials);

        // Planning: the first step goes on the machine it was assigned to.
        $this->asUser($slug, 'Planner');
        $monday = today()->next('Monday')->addWeek();
        $this->get('/planning/schedule')->assertOk()->assertSee($processes[0]);
        $this->putJson("/planning/steps/{$order->steps[0]->id}/slot", ['machine_id' => $order->steps[0]->machine_id, 'start_at' => $monday->format('Y-m-d').'T08:00', 'allow_carry_over' => true])->assertSuccessful();
        $this->assertSame(1, $this->in($slug, fn () => ScheduleSlot::count()));
        $this->get('/planning/load?date='.$monday->toDateString())->assertOk();

        // Material issue, all batches.
        foreach ($order->materials as $material) {
            $left = $material->stock_quantity;
            $quantities = [];

            foreach ($this->in($slug, fn () => MaterialBatch::where('item_id', $material->item_id)->orderBy('id')->get()) as $batch) {
                $taken = bccomp($left, $batch->available_quantity, 6) > 0 ? $batch->available_quantity : $left;
                $left = bcsub($left, $taken, 6);
                $quantities[$batch->id] = Decimal::trim($taken);
            }

            $this->asUser($slug, 'Supervisor')->post("/work-orders/{$order->id}/materials/{$material->item_id}/issue", [
                'submission_key' => (string) Str::uuid(), 'entry_date' => today()->toDateString(), 'quantities' => array_filter($quantities),
            ])->assertSessionHasNoErrors();
        }

        // The operator records every step.
        $planned = Decimal::trim($order->planned_quantity);

        foreach ($order->steps as $step) {
            $this->asUser($slug, 'Operator')->post("/work-orders/progress/{$step->id}", [
                'submission_key' => (string) Str::uuid(), 'machine_id' => $step->machine_id, 'started_at' => now()->subHour()->format('Y-m-d\TH:i'), 'ended_at' => now()->format('Y-m-d\TH:i'), 'accepted_quantity' => $planned,
            ])->assertSessionHasNoErrors();
        }

        $usable = fn (): string => $this->in($slug, fn () => Decimal::trim(Item::withStockLevels()->findOrFail($order->product_id)->stock_usable));
        $this->assertSame('0', $usable(), 'Pieces that wait for inspection must not be in stock.');

        // Every lot is inspected: the first one has 3 rejected and 2 to rework.
        $lots = $this->in($slug, fn () => FinishedLot::with('materials')->orderBy('id')->get());
        $this->assertSame($slug === 'food' ? 2 : $lots->count(), $lots->count());

        foreach ($lots as $index => $lot) {
            $this->assertNotEmpty($lot->materials);
            $this->asUser($slug, 'Inspector')->get("/quality/lots/{$lot->id}/inspect")->assertOk()->assertSee($parameters);
            [$rejected, $rework] = $index === 0 ? ['3', '2'] : ['0', '0'];
            $input = $this->inspection($slug, $lot, bcsub($lot->quantity, bcadd($rejected, $rework)), $rejected, $rework, $order->steps->last()->id);

            if ($index === 0) {
                $this->post("/quality/lots/{$lot->id}/inspect", [...$input, 'defects' => []])->assertSessionHasErrors('defects');
            }

            $this->post("/quality/lots/{$lot->id}/inspect", $input)->assertSessionHasNoErrors();
        }

        $this->assertSame(bcsub($planned, '5'), $usable());

        // Rework is done again and inspected again.
        $this->asUser($slug, 'Operator')->post("/work-orders/progress/{$order->steps->last()->id}", [
            'submission_key' => (string) Str::uuid(), 'rework_lot_id' => $lots[0]->id, 'started_at' => now()->subHour()->format('Y-m-d\TH:i'), 'ended_at' => now()->format('Y-m-d\TH:i'), 'accepted_quantity' => '2',
        ])->assertSessionHasNoErrors();
        $this->assertSame(bcsub($planned, '5'), $usable());
        $this->asUser($slug, 'Inspector')->post("/quality/lots/{$lots[0]->id}/inspect", $this->inspection($slug, $lots[0], '2'))->assertSessionHasNoErrors();
        $this->assertSame(bcsub($planned, '3'), $usable());

        $flow = $this->in($slug, fn () => new ProductionFlow(WorkOrder::with(WorkOrder::FLOW_RELATIONS)->findOrFail($order->id)));
        $this->assertSame('0', Decimal::trim($flow->pendingInspection()));

        $this->get("/work-orders/lots/{$lots[0]->id}")->assertOk();
        $this->get('/quality/rejection-reports')->assertOk()->assertSee($this->in($slug, fn () => Defect::orderBy('id')->first()->name));
        $this->asUser($slug, 'Production Manager')->get('/dashboard')->assertOk()->assertSee($product);
    }

    public function test_food_uses_its_own_words_and_engineering_keeps_the_old_ones(): void
    {
        $this->loadSample('food');
        $this->loadSample('engineering');
        [$bomId, $orderId] = $this->in('food', fn () => [WorkOrder::value('bom_id'), WorkOrder::value('id')]);

        $this->asUser('food', 'Production Manager');
        $this->get('/boms')->assertOk()->assertSee(['BOM (Recipe / Formula) number', 'New BOM (Recipe / Formula)', 'BOM Management (Recipe / Formula)']);
        $this->get('/work-orders')->assertOk()->assertSee(['Create Work Order (Batch Order)', 'All Work Orders (Batch Orders)']);

        foreach (['/dashboard', '/boms', '/boms/create', "/boms/{$bomId}", "/boms/{$bomId}/tree", '/boms/calculator', '/bom-routing', '/work-orders', '/work-orders/create', "/work-orders/{$orderId}", "/work-orders/{$orderId}/materials", '/work-orders/material-issue', '/work-orders/progress', '/work-orders/history',
            '/planning/schedule', '/planning/late-orders', '/planning/load', '/quality/pending', '/quality/results', '/quality/rejection-reports', '/quality/inspection-plans', '/inspection-operations', '/items', '/items/create', '/processes', '/processes/create', '/machines', '/stock', '/stock/receive', '/material-requests', '/material-requests/create', '/stock/outward', '/change-history'] as $page) {
            $html = $this->get($page)->assertOk()->getContent();
            $text = html_entity_decode(strip_tags(preg_replace('#<(script|style)\b.*?</\1>|<!--.*?-->#s', '', $html)));
            preg_match_all('/title="([^"]*)"|placeholder="([^"]*)"|data-confirm="([^"]*)"/', $html, $attributes);
            $this->assertDoesNotMatchRegularExpression('/(?<![\w-])(BOMs?(?![\w-])(?! (Management )?\((Recipe|Formula))|bills? of materials|work orders?\b(?! \(batch order))|(\([^()]*\)) \4/i', $text.' '.implode(' ', $attributes[0]), $page);
        }

        $terms = app(Terminology::class);
        $this->assertSame('No work orders (batch orders) found.', $terms->translate('No work orders found.'));
        $this->assertSame('BOM (recipe / formula)', $terms->translate('Bill of materials'));
        $this->assertSame('BOM (Recipe / Formula) number', $terms->translate($terms->translate('BOM number')));

        $this->asUser('engineering', 'Production Manager');
        $this->get('/boms')->assertOk()->assertSee(['BOM number', 'New BOM', 'BOM Management'])->assertDontSee('Recipe');
        $this->get('/work-orders')->assertOk()->assertSee('Create Work Order')->assertDontSee('Batch Order');
    }

    public function test_food_has_its_own_units_and_every_material_needs_an_expiry_date(): void
    {
        $this->loadSample('food');
        $this->asUser('food', 'Production Manager');

        $material = ['code' => 'MILK', 'name' => 'Milk powder', 'type' => 'material', 'unit' => 'kg', 'status' => 'active'];
        $this->post('/items', [...$material, 'unit' => 'tonne'])->assertSessionHasErrors('unit');
        // Even when the request says otherwise.
        $this->post('/items', [...$material, 'tracks_expiry' => '0'])->assertSessionHasNoErrors();
        $item = Item::where('code', 'MILK')->sole();
        $this->assertTrue($item->tracks_expiry);

        $receipt = ['submission_key' => (string) Str::uuid(), 'item_id' => $item->id, 'batch_number' => 'MK-1', 'received_quantity' => '10', 'received_date' => today()->toDateString(), 'quality_status' => 'accepted'];
        $this->post('/stock/receive', $receipt)->assertSessionHasErrors('expiry_date');
        $this->post('/stock/receive', [...$receipt, 'expiry_date' => today()->addMonth()->toDateString()])->assertSessionHasNoErrors();

        foreach (['FLOUR' => 'kg', 'SUGAR' => 'kg', 'OIL' => 'litre', 'BIS-200' => 'packet'] as $code => $unit) {
            $this->assertSame($unit, Item::where('code', $code)->sole()->unit);
        }
    }

    public function test_an_expired_batch_cannot_be_issued(): void
    {
        $this->loadSample('food');
        $order = $this->in('food', fn () => WorkOrder::sole());
        $batch = $this->in('food', fn () => MaterialBatch::where('batch_number', 'FL-0101')->sole());

        $this->travel(121)->days();
        $this->asUser('food', 'Supervisor')->post("/work-orders/{$order->id}/materials/{$batch->item_id}/issue", [
            'submission_key' => (string) Str::uuid(), 'entry_date' => today()->toDateString(), 'quantities' => [$batch->id => '10'],
        ])->assertSessionHasErrors();
        $this->assertSame('100', Decimal::trim($batch->refresh()->available_quantity));
    }

    public function test_custom_fields_are_validated_saved_and_shown(): void
    {
        $this->loadSample('food');
        $this->asUser('food', 'Production Manager');
        $productId = Item::where('code', 'BIS-200')->value('id');
        $input = ['order_type' => 'stock', 'product_id' => $productId, 'order_quantity' => '10', 'extra_quantity' => '0', 'start_date' => today()->toDateString(), 'due_date' => today()->toDateString(), 'priority' => 'normal'];

        $this->get('/work-orders/create')->assertOk()->assertSee('Pack size');
        $this->post('/work-orders', [...$input, 'custom_values' => ['pack_size' => '3 kg']])->assertSessionHasErrors('custom_values.pack_size');
        $this->post('/work-orders', [...$input, 'custom_values' => ['pack_size' => '500 g', 'hacked' => 'x']])->assertSessionHasNoErrors();

        $order = WorkOrder::latest('id')->first();
        $this->assertSame(['pack_size' => '500 g'], $order->custom_values);
        $this->get("/work-orders/{$order->id}")->assertOk()->assertSee(['Pack size', '500 g']);
        $this->put("/work-orders/{$order->id}", [...$input, 'custom_values' => ['pack_size' => '100 g']])->assertSessionHasNoErrors();
        $this->assertSame(['pack_size' => '100 g'], $order->refresh()->custom_values);

        // A new version copies them, and an edit is in the history.
        $bom = $order->bom;
        $this->get("/boms/{$bom->id}")->assertSee(['Allergens', 'Wheat (gluten)']);
        $this->post("/boms/{$bom->id}/versions")->assertSessionHasNoErrors();
        $draft = $bom->product->boms()->where('version', 2)->sole();
        $this->assertSame($bom->custom_values, $draft->custom_values);
        $this->get("/boms/{$draft->id}/edit")->assertOk()->assertSee('Wheat (gluten)');
    }

    /**
     * All samples pass.
     *
     * @return array<string, mixed>
     */
    private function inspection(string $slug, FinishedLot $lot, string $accepted, string $rejected = '0', string $rework = '0', ?int $reworkStepId = null): array
    {
        return $this->in($slug, function () use ($lot, $accepted, $rejected, $rework, $reworkStepId): array {
            $plan = InspectionPlan::active()->with('items')->where('item_id', $lot->item_id)->sole();

            return [
                'submission_key' => (string) Str::uuid(), 'inspection_plan_id' => $plan->id, 'inspected_at' => now()->format('Y-m-d\TH:i'),
                'results' => $plan->items->mapWithKeys(fn (InspectionPlanItem $item): array => [$item->id => array_fill(0, $item->samplesFor(bcadd(bcadd($accepted, $rejected), $rework), $lot->item()->value('unit')), $item->isMeasured() ? Decimal::trim($item->minimum) : '1')])->all(),
                'accepted_quantity' => Decimal::trim($accepted), 'rejected_quantity' => $rejected, 'rework_quantity' => $rework, 'rework_step_id' => $rework === '0' ? null : $reworkStepId,
                'defects' => $rejected === '0' ? [] : [['defect_id' => Defect::orderBy('id')->value('id'), 'quantity' => $rejected, 'reason' => 'Out of limits']],
            ];
        });
    }
}
