<?php

namespace Tests\Feature\WorkOrders;

use App\Models\BomItem;
use App\Models\Item;
use App\Models\Machine;
use App\Models\MaterialBatch;
use App\Models\ProductionEntry;
use App\Models\WorkOrder;
use App\Support\ProductionFlow;
use Illuminate\Support\Str;

class ProductionTest extends WorkOrderTestCase
{
    private function flow(WorkOrder $order): ProductionFlow
    {
        return new ProductionFlow($order->fresh(WorkOrder::FLOW_RELATIONS));
    }

    public function test_material_is_issued_from_eligible_batches_only_and_only_once(): void
    {
        $good = $this->batch('GOOD', '150');
        $order = $this->released();
        $bag = "issue-{$this->steel->id}";

        foreach (['rejected', 'blocked', 'expired', 'pending'] as $status) {
            $bad = MaterialBatch::factory()->for($this->steel)->create(['quality_status' => $status]);
            $this->issue($order, [$bad->id => '1'])->assertSessionHasErrorsIn($bag, 'batch_id');
        }

        $other = $this->batch('OTHER', '10', Item::factory()->create());
        $this->issue($order, [$other->id => '1'])->assertSessionHasErrorsIn($bag, 'batch_id');
        $this->issue($order, [$good->id => '151'])->assertSessionHasErrorsIn($bag, 'quantity');
        $this->issue($order, [$good->id => '-1'])->assertSessionHasErrorsIn($bag, "quantities.{$good->id}");
        $this->issue($order, [])->assertSessionHasErrorsIn($bag, 'quantities');

        $key = ['submission_key' => (string) Str::uuid()];
        $this->issue($order, [$good->id => '100'], null, $key)->assertSessionHasNoErrors();
        $this->issue($order, [$good->id => '100'], null, $key)->assertSessionHasErrorsIn($bag, 'submission_key');
        $this->assertSame('50', $this->usable($this->steel));

        $more = $this->batch('MORE', '500');
        $this->issue($order, [$more->id => '111'])->assertSessionHasErrorsIn($bag, 'quantities');
        // Either both batches are issued or none.
        $this->issue($order, [$good->id => '51', $more->id => '10'])->assertSessionHasErrorsIn($bag);
        $this->issue($order, [$good->id => '50', $more->id => '60'])->assertSessionHasNoErrors();
        $this->assertSame('440', $this->usable($this->steel));
    }

    public function test_material_of_a_work_order_is_not_returned_on_the_batch_page(): void
    {
        $batch = $this->batch('B1', '210');
        $order = $this->released();
        $this->issue($order, [$batch->id => '210']);

        $this->as('Production Manager')->post("/stock/batches/{$batch->id}/return", ['submission_key' => (string) Str::uuid(), 'entry_date' => today()->toDateString(), 'quantity' => '1', 'reference' => 'x'])
            ->assertSessionHasErrorsIn('return', 'quantity');
        $this->get("/stock/batches/{$batch->id}")->assertOk()->assertSee('Material issued to a work order is returned on its Material Issue page.');
    }

    public function test_partial_entries_and_rework_add_up(): void
    {
        $batch = $this->batch('B1', '210');
        $order = $this->released();
        $this->issue($order, [$batch->id => '210']);
        $cutting = $this->step($order, 'Cutting');

        $this->progress($order, 'Cutting', '300', ['rework_quantity' => '10', 'rejected_quantity' => '5'])->assertSessionHasErrors('rework_step_id');
        $this->progress($order, 'Cutting', '300', ['rework_quantity' => '10', 'rejected_quantity' => '5', 'rework_step_id' => $this->step($order, 'Bending')->id])->assertSessionHasErrors('rework_step_id');
        $this->progress($order, 'Cutting', '300', ['rework_quantity' => '10', 'rejected_quantity' => '5', 'rework_step_id' => $cutting->id])->assertSessionHasNoErrors();
        $this->progress($order, 'Cutting', '200', ['rework_quantity' => '5', 'rejected_quantity' => '5', 'rework_step_id' => $cutting->id])->assertSessionHasNoErrors();

        $flow = $this->flow($order);
        $this->assertSame(['500.000000', '15.000000', '10.000000', '15.000000'], [$flow->recorded($cutting, 'accepted'), $flow->recorded($cutting, 'rework'), $flow->recorded($cutting, 'rejected'), $flow->waitingAt($cutting)]);
        $this->assertSame('515.000000', $flow->remaining());

        $this->progress($order, 'Cutting', '16')->assertSessionHasErrors('accepted_quantity');
        $this->progress($order, 'Cutting', '15')->assertSessionHasNoErrors();
        $this->assertSame(['done', 'waiting'], [$this->flow($order)->stepStatus($cutting)->value, $this->flow($order)->stepStatus($this->step($order, 'Bending'))->value]);

        // 5 of 515 go back from welding to cutting and pass every step again.
        $this->progress($order, 'Bending', '515');
        $this->progress($order, 'Welding', '510', ['rework_quantity' => '5', 'rework_step_id' => $cutting->id])->assertSessionHasNoErrors();
        $this->changeStatus($order, 'completed')->assertSessionHasErrors('status');
        foreach (['Cutting', 'Bending', 'Welding'] as $process) {
            $this->progress($order, $process, '5')->assertSessionHasNoErrors();
        }

        $flow = $this->flow($order);
        $this->assertSame(['0.000000', '515.000000', '10.000000', 100], [$flow->remaining(), $flow->finished(), $flow->rejectedInProduction(), $flow->percent()]);
        // Rejected pieces used their steel too.
        $this->assertEquals(210, $order->consumptions()->sum('quantity'));
        $this->inspect($this->lot($order, 'FG-A'), '515')->assertSessionHasNoErrors();
        $this->changeStatus($order, 'completed')->assertSessionHasNoErrors();
        $this->changeStatus($order, 'closed')->assertSessionHasNoErrors();
    }

    public function test_rework_from_inspection_returns_to_its_lot_and_is_inspected_again(): void
    {
        [$a, $b] = [$this->batch('A', '20'), $this->batch('B', '20')];
        $order = $this->released('100');
        $this->issue($order, [$a->id => '20', $b->id => '20']);
        foreach (['Cutting', 'Bending', 'Welding'] as $process) {
            $this->progress($order, $process, '50');
        }
        $lot = $this->lot($order, 'FG-A');

        $this->inspect($lot, '40', '0', ['rework_quantity' => '10'])->assertSessionHasErrors('rework_step_id');
        $this->inspect($lot, '40', '0', ['rework_quantity' => '10', 'rework_step_id' => $this->step($order, 'Bending')->id])->assertSessionHasNoErrors();
        $this->assertSame('40', $this->usable($this->bom->product));

        // The second half is made from batch B while the rework is under way.
        foreach (['Cutting', 'Bending', 'Welding'] as $process) {
            $this->progress($order, $process, '50')->assertSessionHasNoErrors();
        }
        $this->changeStatus($order, 'completed')->assertSessionHasErrors('status');
        $this->progress($order, 'Bending', '11', ['rework_lot_id' => $lot->id])->assertSessionHasErrors('accepted_quantity');
        $this->progress($order, 'Bending', '9', ['rework_lot_id' => $lot->id, 'rejected_quantity' => '1'])->assertSessionHasNoErrors();
        $this->as('Supervisor')->get("/work-orders/progress/{$this->step($order, 'Welding')->id}")->assertOk()->assertSee('Rework of FG-A from inspection: 9');
        $this->progress($order, 'Welding', '9', ['rework_lot_id' => $lot->id])->assertSessionHasNoErrors();

        $this->assertSame(['50.000000', '9.000000'], [$lot->refresh()->quantity, $lot->pendingQuantity()]);
        $this->inspect($lot, '9')->assertSessionHasNoErrors();
        $this->inspect($this->lot($order, 'FG-B'), '50')->assertSessionHasNoErrors();
        $this->assertSame('99', $this->usable($this->bom->product));
        $this->assertEquals([20, 20], [$lot->materials()->sum('quantity'), $this->lot($order, 'FG-B')->materials()->sum('quantity')]);
        $this->assertDatabaseHas('material_batches', ['batch_number' => "{$order->number()}-FG-A", 'received_quantity' => '49']);
        $this->changeStatus($order, 'completed')->assertSessionHasNoErrors();
    }

    public function test_a_wrong_entry_is_reversed_and_never_deleted(): void
    {
        [$a, $b] = [$this->batch('A', '150'), $this->batch('B', '60')];
        $order = $this->released();
        $this->issue($order, [$a->id => '150', $b->id => '60']);
        $this->progress($order, 'Cutting', '525');
        $this->progress($order, 'Bending', '525');
        $this->progress($order, 'Welding', '400');
        [$cutting, , $first, $second] = ProductionEntry::orderBy('id')->get()->all();
        $this->assertSame(['375.000000', '25.000000'], [$first->accepted_quantity, $second->accepted_quantity]);
        $reverse = fn (ProductionEntry $entry) => $this->as('Supervisor')->post("/work-orders/entries/{$entry->id}/reverse", ['reason' => 'Typing mistake']);

        $reverse($cutting)->assertSessionHasErrors('reason');
        $reverse($first)->assertSessionHasNoErrors();
        $reverse($first)->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('production_entries', 5);
        $this->assertSame('0.000000', $this->lot($order, 'FG-A')->quantity);

        // The freed steel is used again, in the same lot as before.
        $this->progress($order, 'Welding', '500')->assertSessionHasNoErrors();
        $this->assertSame(['375.000000', '150.000000'], [$this->lot($order, 'FG-A')->quantity, $this->lot($order, 'FG-B')->quantity]);
        $this->inspect($this->lot($order, 'FG-B'), '150');
        $reverse($second)->assertSessionHasErrors('reason');
        $this->as('Production Manager')->post("/work-orders/entries/{$second->id}/reverse", ['reason' => 'x'])->assertForbidden();
        $this->get("/work-orders/{$order->id}")->assertOk()->assertSee(['Reversed by entry', 'Typing mistake']);
    }

    public function test_every_material_can_start_a_new_lot(): void
    {
        $wire = Item::factory()->create(['code' => 'RM-WIRE', 'unit' => 'kg']);
        BomItem::factory()->for($this->bom)->for($wire)->create(['quantity' => '30', 'unit' => 'g', 'routing_step_id' => $this->bom->routingSteps()->where('process_name', 'Welding')->value('id')]);
        $steel = $this->batch('S1', '40');
        [$one, $two] = [$this->batch('W1', '1', $wire), $this->batch('W2', '5', $wire)];
        $order = $this->released('100');
        $this->issue($order, [$steel->id => '40']);
        $this->issue($order, [$one->id => '1', $two->id => '2'], $wire)->assertSessionHasNoErrors();

        // Two pieces are lost before welding: they used steel but no wire.
        $this->progress($order, 'Cutting', '98', ['rejected_quantity' => '2'])->assertSessionHasNoErrors();
        $this->progress($order, 'Bending', '98');
        $this->progress($order, 'Welding', '98')->assertSessionHasNoErrors();

        // 1 kg of wire is enough for 33 pieces; piece 34 needs both batches and opens FG-B.
        $this->assertSame(['33.000000', '65.000000'], $order->lots()->pluck('quantity')->all());
        $this->assertEquals([$steel->id => 40, $one->id => 1, $two->id => 1.94], $order->consumptions()->get()->groupBy('material_batch_id')->map->sum('quantity')->map(fn ($sum): float => round($sum, 6))->all());
        $this->assertTrue($this->lot($order, 'FG-B')->materials->contains('material_batch_id', $one->id));

        // The spare 0.06 kg has to go back before the order can be closed.
        $order->lots->each(fn ($lot) => $this->inspect($lot, rtrim(rtrim($lot->quantity, '0'), '.')));
        $this->changeStatus($order, 'completed')->assertSessionHasNoErrors();
        $this->changeStatus($order, 'closed')->assertSessionHasErrors('status');
        $this->returnMaterial($order, $two, '0.06')->assertSessionHasNoErrors();
        $this->changeStatus($order, 'closed')->assertSessionHasNoErrors();
    }

    public function test_uneven_requirements_are_used_up_exactly(): void
    {
        $this->bom->update(['base_quantity' => '3']);
        $this->bom->items()->update(['quantity' => '200']);
        [$a, $b] = [$this->batch('A', '250'), $this->batch('B', '216.666667')];
        $order = $this->released('7');
        $this->issue($order, [$a->id => '250', $b->id => '216.666667'])->assertSessionHasNoErrors();
        $this->progress($order, 'Cutting', '7');
        $this->progress($order, 'Bending', '7');

        foreach (['1', '1', '3', '2'] as $quantity) {
            $this->progress($order, 'Welding', $quantity)->assertSessionHasNoErrors();
        }

        $this->assertSame(['3.000000', '4.000000'], $order->lots()->pluck('quantity')->all());
        $this->assertSame('466.666667', number_format((float) $order->consumptions()->sum('quantity'), 6, '.', ''));
    }

    public function test_pieces_cannot_be_finished_without_issued_material(): void
    {
        $batch = $this->batch('B1', '150');
        $order = $this->released();
        $this->issue($order, [$batch->id => '150']);
        $this->progress($order, 'Cutting', '525');
        $this->progress($order, 'Bending', '525');

        $this->progress($order, 'Welding', '376')->assertSessionHasErrors(['accepted_quantity' => 'Not enough material is issued: 0.4 kg more of RM-001 – Steel is needed for these pieces.']);
        $this->assertDatabaseCount('finished_lots', 0);
        $this->progress($order, 'Welding', '375')->assertSessionHasNoErrors();
    }

    public function test_operators_only_see_and_record_their_own_steps(): void
    {
        $order = $this->released();
        $step = $this->step($order, 'Cutting');
        $machine = Machine::factory()->create();
        $operator = $this->user('Operator');

        $this->as('Operator')->get('/profile'); // Uses up the message of the release.
        $this->get('/work-orders/progress')->assertOk()->assertDontSee($order->number());
        $this->get("/work-orders/progress/{$step->id}")->assertForbidden();
        $this->as('Supervisor')->patch("/work-orders/steps/{$step->id}/assignment", ['operator_id' => $operator->id, 'machine_id' => $machine->id])->assertSessionHasErrors('machine_id');
        $this->patch("/work-orders/steps/{$step->id}/assignment", ['operator_id' => $this->user('Planner')->id])->assertSessionHasErrors('operator_id');
        $machine = Machine::factory()->create(['machine_type_id' => $step->machine_type_id ?? $this->bom->routingSteps()->first()->process->machineTypes()->value('machine_types.id')]);
        $this->patch("/work-orders/steps/{$step->id}/assignment", ['operator_id' => $operator->id, 'machine_id' => $machine->id])->assertSessionHasNoErrors();

        $this->as('Operator')->get('/work-orders/progress')->assertOk()->assertSee($order->number())->assertSee('Cutting')->assertDontSee('2. Bending');
        $this->get("/work-orders/progress/{$step->id}")->assertOk();
        $input = ['submission_key' => (string) Str::uuid(), 'started_at' => now()->subHour()->format('Y-m-d\TH:i'), 'ended_at' => now()->format('Y-m-d\TH:i'), 'accepted_quantity' => '5', 'operator_id' => $this->user('Supervisor')->id, 'machine_id' => $machine->id];
        $this->post("/work-orders/progress/{$step->id}", $input)->assertSessionHasNoErrors();
        $this->post("/work-orders/progress/{$step->id}", $input)->assertSessionHasErrors('submission_key');
        $this->post("/work-orders/progress/{$this->step($order, 'Bending')->id}", $input)->assertForbidden();

        $entry = ProductionEntry::sole();
        $this->assertSame([$operator->id, $operator->id], [$entry->operator_id, $entry->created_by]);
        $this->post("/work-orders/entries/{$entry->id}/reverse", ['reason' => 'x'])->assertForbidden();
        $this->get("/work-orders/{$order->id}")->assertForbidden();
        $this->put("/boms/{$this->bom->id}")->assertForbidden();
    }

    public function test_inspection_rules(): void
    {
        $batch = $this->batch('B1', '4');
        $order = $this->released('10');
        $this->issue($order, [$batch->id => '4']);
        foreach (['Cutting', 'Bending', 'Welding'] as $process) {
            $this->progress($order, $process, '10');
        }
        $lot = $this->lot($order, 'FG-A');

        $this->as('Inspector')->get("/quality/lots/{$lot->id}/inspect")->assertOk()->assertSee('B1');
        $this->inspect($lot, '9')->assertSessionHasErrors('accepted_quantity');
        $this->inspect($lot, '11')->assertSessionHasErrors('accepted_quantity');
        $this->inspect($lot, '8', '2', ['defects' => []])->assertSessionHasErrors('defects');
        $this->inspect($lot, '8', '2', ['defects' => [['defect_id' => 1, 'quantity' => '2', 'reason' => '']]])->assertSessionHasErrors('defects.0.reason');
        $this->assertDatabaseCount('inspections', 0);
        $this->assertSame('0', $this->usable($this->bom->product));

        foreach (['Quality Manager', 'Production Manager', 'Supervisor', 'Operator'] as $role) {
            $this->as($role)->post("/quality/lots/{$lot->id}/inspect")->assertForbidden();
        }

        $key = ['submission_key' => (string) Str::uuid()];
        $this->inspect($lot, '8', '2', $key)->assertSessionHasNoErrors();
        $this->inspect($lot, '8', '2', $key)->assertSessionHasErrors('submission_key');
        $this->assertSame('8', $this->usable($this->bom->product));
        $this->as('Quality Manager')->get('/quality/results')->assertOk()->assertSee(['FG-A', 'Porous weld']);
        $this->as('Planner')->get("/items/{$this->bom->product_id}")->assertOk()->assertSee('Finished goods stock');
    }
}
