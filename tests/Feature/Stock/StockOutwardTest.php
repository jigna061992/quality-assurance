<?php

namespace Tests\Feature\Stock;

use App\Models\AuditLog;
use App\Models\Item;
use App\Models\StockEntry;
use App\Models\WorkOrder;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\WorkOrders\WorkOrderTestCase;

/**
 * 525 pieces need 210 kg steel.
 */
class StockOutwardTest extends WorkOrderTestCase
{
    public function test_material_leaves_the_store_first_expiry_first_and_counts_for_the_work_order(): void
    {
        $order = $this->released();
        $late = $this->batch('B-LATE', '100');
        $soon = $this->batch('B-SOON', '150');
        $soon->update(['expiry_date' => today()->addDays(5)]);

        $this->as('Production Manager')->get('/stock/outward')->assertOk()->assertSee($order->number());
        $this->get("/stock/outward?work_order_id={$order->id}")->assertOk()->assertSee(['RM-001', '210 kg still to issue', '250 available']);
        $this->outward($order, '200', ['requested_quantity' => '210', 'notes' => 'First load'])->assertSessionHasNoErrors()->assertRedirect("/stock/outward?work_order_id={$order->id}");

        $this->assertSame(['50.000000', '0.000000'], [$late->refresh()->available_quantity, $soon->refresh()->available_quantity]);
        $entries = StockEntry::where('type', 'issued')->orderBy('id')->get();
        $this->assertSame([[$soon->id, '150.000000', '-150.000000', '0.000000'], [$late->id, '100.000000', '-50.000000', '50.000000']], $entries->map(fn (StockEntry $entry): array => [$entry->material_batch_id, $entry->previousBalance(), $entry->quantity, $entry->balance_after])->all());
        $this->assertSame([[$order->id, $order->number(), '210.000000', 'First load', $this->user('Production Manager')->id]], $entries->map(fn (StockEntry $entry): array => [$entry->work_order_id, $entry->reference, $entry->requested_quantity, $entry->notes, $entry->created_by])->unique()->all());
        $this->assertSame('in_progress', $order->refresh()->status->value);

        // The Supervisor's page reads the same ledger: only 10 kg remain.
        $this->issue($order, [$late->id => '11'])->assertSessionHasErrors('quantities', null, "issue-{$this->steel->id}");
        $this->issue($order, [$late->id => '10'])->assertSessionHasNoErrors();
        $this->as('Production Manager')->get("/stock/outward?work_order_id={$order->id}")->assertSee('Nothing to issue');
        $this->get('/stock/entries')->assertOk()->assertSee(['Previous', 'Updated balance', 'Requested 210', $order->number()]);
    }

    public function test_wrong_quantities_and_repeated_forms_change_nothing(): void
    {
        $order = $this->released();
        $this->batch('B-1', '100');

        $this->outward($order, '101')->assertSessionHasErrors('issued_quantity');
        $this->outward($order, '50', ['requested_quantity' => '40'])->assertSessionHasErrors('issued_quantity');
        $this->outward($order, '0')->assertSessionHasErrors('issued_quantity');
        $this->outward($order, '-5')->assertSessionHasErrors('issued_quantity');
        $this->outward($order, '5', ['item_id' => 999])->assertSessionHasErrors('item_id');
        $this->outward($order, '5', ['item_id' => Item::factory()->create()->id])->assertSessionHasErrors('issued_quantity');
        $this->outward($this->draft(), '5')->assertSessionHasErrors('work_order_id');
        $this->assertSame('100', $this->usable($this->steel));

        $key = (string) Str::uuid();
        $this->outward($order, '30', ['submission_key' => $key])->assertSessionHasNoErrors();
        $this->outward($order, '30', ['submission_key' => $key])->assertSessionHasErrors('submission_key');
        $this->assertSame('70', $this->usable($this->steel));

        $this->batch('B-2', '500');
        $this->outward($order, '181')->assertSessionHasErrors('issued_quantity');
    }

    public function test_a_deactivated_material_takes_no_new_transactions_but_can_be_returned(): void
    {
        $order = $this->released();
        $batch = $this->batch('B-1', '100');
        $this->outward($order, '30')->assertSessionHasNoErrors();
        $this->steel->toggleStatus($this->user('Production Manager'));
        $movement = fn (array $fields): array => ['submission_key' => (string) Str::uuid(), 'entry_date' => today()->toDateString(), ...$fields];

        $this->outward($order, '10')->assertSessionHasErrors('item_id');
        $this->issue($order, [$batch->id => '10'])->assertSessionHasErrors('quantities', null, "issue-{$this->steel->id}");
        $this->as('Production Manager')->post("/stock/items/{$this->steel->id}/issue", $movement(['quantity' => '1', 'reference' => 'X']))->assertSessionHasErrors('quantity');
        $this->post("/stock/batches/{$batch->id}/adjust", $movement(['direction' => 'increase', 'quantity' => '1', 'notes' => 'Count']))->assertSessionHasErrors('quantity', null, 'adjustment');
        $this->post('/stock/receive', $movement(['item_id' => $this->steel->id]))->assertSessionHasErrors('item_id');
        $this->get("/stock/outward?work_order_id={$order->id}")->assertSee('Deactivated, so it cannot be issued');
        $this->assertSame('70', $this->usable($this->steel));

        $this->returnMaterial($order, $batch, '30')->assertSessionHasNoErrors();
        $this->assertSame('100', $this->usable($this->steel));
    }

    public function test_only_the_production_manager_uses_the_page(): void
    {
        $order = $this->released();

        foreach (['Planner', 'Supervisor', 'Operator', 'Inspector', 'Quality Manager', 'Administrator'] as $role) {
            $this->as($role)->get('/stock/outward')->assertForbidden();
            $this->postJson('/stock/outward', ['work_order_id' => $order->id])->assertForbidden();
        }

        // Recording progress has no permission on its route: the controller checks the step.
        $step = $this->step($order, 'Cutting');
        $this->as('Administrator')->get("/work-orders/progress/{$step->id}")->assertForbidden();
        $this->post("/work-orders/progress/{$step->id}")->assertForbidden();

        auth()->logout();
        $this->getJson('/stock/outward')->assertUnauthorized();
        $this->as('Production Manager')->postJson('/stock/outward')->assertUnprocessable();
    }

    public function test_the_overview_counts_materials_and_adds_up_per_unit(): void
    {
        $order = $this->released();
        $this->batch('B-1', '100');
        $this->outward($order, '30');
        $this->steel->update(['minimum_stock' => '71']);
        Item::factory()->create(['code' => 'RM-NONE', 'unit' => 'litre']);
        $this->batch('B-2', '5', Item::factory()->create(['code' => 'RM-FULL']));

        $this->as('Production Manager')->get('/stock')->assertOk()
            ->assertViewHas('counts', ['total' => 3, 'low' => 1, 'out' => 1])
            ->assertViewHas('totals', fn ($totals): bool => $totals->map(fn ($row): array => [$row->unit, (float) $row->available, (float) $row->inward, (float) $row->outward])->all() === [['kg', 75.0, 105.0, 30.0], ['litre', 0.0, 0.0, 0.0]]);
        $this->get('/stock?level=low')->assertSee('RM-001')->assertDontSee(['RM-NONE', 'RM-FULL']);
        $this->get('/stock?level=out')->assertSee('RM-NONE')->assertDontSee(['RM-001', 'RM-FULL']);
    }

    public function test_every_stock_change_is_in_the_audit_log(): void
    {
        $order = $this->released();
        $batch = $this->batch('B-1', '100');
        $this->outward($order, '30');
        $this->post("/stock/batches/{$batch->id}/adjust", ['submission_key' => (string) Str::uuid(), 'entry_date' => today()->toDateString(), 'direction' => 'decrease', 'quantity' => '5', 'notes' => 'Count'])->assertSessionHasNoErrors();

        $logs = AuditLog::where('record_type', 'material_batches')->orderBy('id')->get();
        $this->assertSame(['stock_received', 'stock_issued', 'stock_adjusted'], $logs->pluck('action')->all());
        $this->assertEquals([70, 65], [$logs[2]->old_values['available_quantity'], $logs[2]->new_values['available_quantity']]);
        $this->get('/change-history?record_type=material_batches')->assertOk()->assertSee(['RM-001, batch B-1', 'Stock adjusted', 'Available quantity: 70 to 65']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function outward(WorkOrder $order, string $quantity, array $overrides = []): TestResponse
    {
        return $this->as('Production Manager')->post('/stock/outward', [
            'submission_key' => (string) Str::uuid(), 'entry_date' => today()->toDateString(), 'work_order_id' => $order->id, 'item_id' => $this->steel->id,
            'requested_quantity' => bccomp($quantity, '1', 6) > 0 ? $quantity : '1', 'issued_quantity' => $quantity, ...$overrides,
        ]);
    }
}
