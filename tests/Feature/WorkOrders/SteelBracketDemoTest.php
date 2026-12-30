<?php

namespace Tests\Feature\WorkOrders;

use App\Models\Bom;
use App\Models\Item;
use App\Models\MaterialBatch;
use App\Models\StockEntry;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoWorkOrderSeeder;

class SteelBracketDemoTest extends WorkOrderTestCase
{
    public function test_an_order_for_500_brackets_ends_with_507_pieces_in_stock(): void
    {
        $first = $this->batch('RM-0228', '150');

        // Create: 500 + 25 = 525 pieces need 210 kg; only 150 kg is there.
        $this->as('Planner')->get("/work-orders/preview?product_id={$this->bom->product_id}&planned_quantity=525")->assertOk()
            ->assertSeeInOrder(['Material is short', 'RM-001 – Steel', '210', '150', '60', 'RM-0228: 150', 'Cutting', 'Bending', 'Welding']);
        $this->post('/work-orders', $this->orderInput())->assertSessionHasNoErrors();
        $order = WorkOrder::sole();
        $this->assertSame(['525.000000', 'draft'], [$order->planned_quantity, $order->status->value]);

        $this->release($order)->assertSessionHasErrors(['shortage_reason' => 'Material is short: 60 kg of Steel. Enter a reason to release anyway.']);
        $this->assertDatabaseCount('work_order_steps', 0);
        $this->release($order, 'The rest arrives tomorrow.')->assertSessionHasNoErrors();
        $this->assertSame(['released', 'The rest arrives tomorrow.'], [$order->refresh()->status->value, $order->shortage_reason]);
        $this->assertSame(['Cutting', 'Bending', 'Welding'], $order->steps()->pluck('process_name')->all());
        $this->assertSame('210.000000', $order->materials()->sole()->stock_quantity);

        // Issue 150 kg and 60 kg.
        $this->issue($order, [$first->id => '150'])->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $order->refresh()->status->value);
        $second = $this->batch('RM-0231', '60');
        $this->issue($order, [$second->id => '60'])->assertSessionHasNoErrors();
        $this->assertSame('0', $this->usable($this->steel));
        $this->assertSame(['-150.000000', '-60.000000'], $order->stockEntries()->orderBy('id')->pluck('quantity')->all());

        // Produce.
        $this->progress($order, 'Bending', '1')->assertSessionHasErrors('accepted_quantity');
        $this->progress($order, 'Cutting', '526')->assertSessionHasErrors('accepted_quantity');
        $this->progress($order, 'Cutting', '300')->assertSessionHasNoErrors();
        $this->progress($order, 'Bending', '301')->assertSessionHasErrors('accepted_quantity');
        $this->progress($order, 'Cutting', '225')->assertSessionHasNoErrors();
        $this->progress($order, 'Bending', '525')->assertSessionHasNoErrors();
        $this->changeStatus($order, 'completed')->assertSessionHasErrors('status');
        $this->progress($order, 'Welding', '525')->assertSessionHas('success', 'The progress was recorded: 375 in FG-A and 150 in FG-B. Waiting for final inspection.');

        // Two lots, each traceable to its own steel.
        [$lotA, $lotB] = [$this->lot($order, 'FG-A'), $this->lot($order, 'FG-B')];
        $this->assertSame(['375.000000', '150.000000'], [$lotA->quantity, $lotB->quantity]);
        $this->assertSame([[$first->id, '150.000000']], $lotA->materials->map(fn ($row): array => [$row->material_batch_id, $row->quantity])->all());
        $this->assertSame([[$second->id, '60.000000']], $lotB->materials->map(fn ($row): array => [$row->material_batch_id, $row->quantity])->all());

        // Nothing is in stock before the inspection.
        $product = $this->bom->product;
        $this->assertSame('0', $this->usable($product));
        $this->as('Inspector')->get('/quality/pending')->assertOk()->assertSeeInOrder(['FG-A', '375', 'FG-B', '150']);
        $this->changeStatus($order, 'completed')->assertSessionHasErrors(['status' => 'Waiting for final inspection: 525 piece.']);
        $this->inspect($lotA, '365', '10')->assertSessionHasNoErrors();
        $this->inspect($lotB, '142', '8')->assertSessionHasNoErrors();
        $this->assertSame('507', $this->usable($product));
        $this->assertSame(
            ['365' => "{$order->number()}-FG-A", '142' => "{$order->number()}-FG-B"],
            MaterialBatch::whereBelongsTo($product)->get()->mapWithKeys(fn (MaterialBatch $batch): array => [(int) $batch->available_quantity => $batch->batch_number])->all(),
        );
        $this->assertDatabaseHas('inspection_defects', ['quantity' => '10']);
        $this->assertDatabaseHas('inspection_defects', ['quantity' => '8']);

        // Everything about FG-B in one place.
        $this->get("/work-orders/lots/{$lotB->id}")->assertOk()->assertSee(['RM-0231', '60 kg', 'Porous weld'])->assertDontSee('RM-0228');
        $this->get("/work-orders/{$order->id}")->assertOk()->assertSee(['FG-A', 'FG-B', 'RM-0228', 'Quality accepted', '507', '18']);
        $this->as('Planner')->get('/dashboard')->assertOk()->assertSee(['507', '3.4%']);

        $this->changeStatus($order, 'completed')->assertSessionHasNoErrors();
        $this->changeStatus($order, 'closed')->assertSessionHasNoErrors();
        $this->assertSame(
            ['draft', 'released', 'in_progress', 'completed', 'closed'],
            $order->statusLogs()->orderBy('id')->get()->map(fn ($log): string => $log->to_status->value)->all(),
        );
        $this->progress($order, 'Cutting', '1')->assertSessionHasErrors('accepted_quantity');
    }

    public function test_demo_seeder_prepares_the_order_once_and_reuses_existing_records(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoWorkOrderSeeder::class);
        $this->seed(DemoWorkOrderSeeder::class);

        $order = WorkOrder::sole();
        $this->assertSame(['ABC Industries', 'PO-1001', '525.000000', 'draft'], [$order->customer_name, $order->customer_order_number, $order->planned_quantity, $order->status->value]);
        $this->assertSame([1, 2, 2], [Bom::count(), MaterialBatch::count(), StockEntry::count()]);
        $this->actingAs(User::where('email', 'production.manager@example.test')->sole())->get("/work-orders/{$order->id}")->assertOk()
            ->assertSeeInOrder(['Material is short', '210', '210', '150', '60', 'Reason for releasing with a shortage']);
        $this->assertSame(1, Item::where('code', 'SB-10')->count());
    }
}
