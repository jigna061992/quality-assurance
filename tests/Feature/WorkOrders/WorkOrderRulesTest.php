<?php

namespace Tests\Feature\WorkOrders;

use App\Models\Bom;
use App\Models\Item;
use App\Models\WorkOrder;
use App\Services\BOMUsageChecker;
use PHPUnit\Framework\Attributes\TestWith;

class WorkOrderRulesTest extends WorkOrderTestCase
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    #[TestWith([['order_quantity' => '0'], 'order_quantity'])]
    #[TestWith([['order_quantity' => '1.5'], 'order_quantity'])]
    #[TestWith([['extra_quantity' => '-1'], 'extra_quantity'])]
    #[TestWith([['customer_name' => ''], 'customer_name'])]
    #[TestWith([['customer_order_number' => ''], 'customer_order_number'])]
    #[TestWith([['due_date' => '2001-01-01'], 'due_date'])]
    #[TestWith([['priority' => 'whenever'], 'priority'])]
    #[TestWith([['product_id' => 0], 'product_id'])]
    public function test_invalid_orders_are_rejected(array $overrides, string $field): void
    {
        $this->as('Planner')->post('/work-orders', $this->orderInput($overrides))->assertSessionHasErrors($field);

        $this->assertDatabaseCount('work_orders', 0);
    }

    public function test_product_needs_an_active_bom(): void
    {
        $this->as('Planner');
        $this->post('/work-orders', $this->orderInput(['product_id' => Item::factory()->product()->create()->id]))->assertSessionHasErrors('product_id');
        $this->post('/work-orders', $this->orderInput(['product_id' => $this->steel->id]))->assertSessionHasErrors('product_id');
        $this->bom->product->update(['status' => 'inactive']);
        $this->post('/work-orders', $this->orderInput())->assertSessionHasErrors('product_id');
        $this->get("/work-orders/preview?product_id={$this->bom->product_id}")->assertOk()->assertSee('Select an active finished product.');
    }

    public function test_stock_order_needs_no_customer_and_a_draft_can_be_edited(): void
    {
        $this->as('Planner')->post('/work-orders', $this->orderInput(['order_type' => 'stock', 'customer_name' => '', 'customer_order_number' => '', 'extra_quantity' => '']))->assertSessionHasNoErrors();
        $order = WorkOrder::sole();
        $this->get("/work-orders/{$order->id}/edit")->assertOk();
        $this->put("/work-orders/{$order->id}", $this->orderInput(['order_quantity' => '100', 'extra_quantity' => '5']))->assertSessionHasNoErrors();

        $this->assertSame('105.000000', $order->refresh()->planned_quantity);
        $this->assertStringContainsString('Order quantity: 500 to 100', $order->statusLogs()->latest('id')->value('reason'));

        $this->release($order, 'Later')->assertSessionHasNoErrors();
        $this->as('Planner')->put("/work-orders/{$order->id}", $this->orderInput())->assertSessionHasErrors('status');
    }

    public function test_later_bom_changes_do_not_reach_a_released_order(): void
    {
        $order = $this->released();
        $this->bom->items()->update(['quantity' => '9']);
        $this->bom->routingSteps()->update(['process_name' => 'Changed']);

        $this->assertSame(['0.400000', '210.000000'], [$order->materials()->sole()->quantity_per_base, $order->materials()->sole()->stock_quantity]);
        $this->assertSame(['Cutting', 'Bending', 'Welding'], $order->steps()->pluck('process_name')->all());
        $this->assertTrue(app(BOMUsageChecker::class)->isReferencedByWorkOrder($this->bom));
    }

    public function test_release_notices_a_newly_activated_bom(): void
    {
        $order = $this->draft();
        $this->bom->forceFill(['status' => 'inactive'])->save();
        $new = Bom::factory()->active()->for($this->bom->product, 'product')->create(['version' => 2]);
        $new->items()->create(['item_id' => $this->steel->id, 'quantity' => '1', 'unit' => 'kg', 'wastage_percent' => '0']);
        $new->routingSteps()->create(['step_number' => 10, 'process_name' => 'Cutting', 'machine_group_id' => $this->bom->routingSteps()->value('machine_group_id')]);

        $this->release($order, 'Later')->assertSessionHasErrors('bom_id');
        $this->bom = $new;
        $this->release($order, 'Later')->assertSessionHasNoErrors();

        $this->assertSame($new->id, $order->refresh()->bom_id);
        $this->assertSame('525.000000', $order->materials()->sole()->stock_quantity);
    }

    public function test_statuses_only_change_as_allowed(): void
    {
        $order = $this->draft();

        foreach (['on_hold', 'in_progress', 'completed', 'closed', 'released'] as $status) {
            $this->changeStatus($order, $status, 'x')->assertSessionHasErrors('status');
        }

        $this->release($order, 'Later');
        $this->changeStatus($order, 'in_progress')->assertSessionHasErrors('status');
        $this->changeStatus($order, 'on_hold')->assertSessionHasErrors('reason');
        $this->changeStatus($order, 'on_hold', 'Machine down')->assertSessionHasNoErrors();
        $this->progress($order, 'Cutting', '1')->assertSessionHasErrors('accepted_quantity');
        $this->changeStatus($order, 'in_progress')->assertSessionHasErrors('status');
        $this->changeStatus($order, 'released')->assertSessionHasNoErrors();

        $this->progress($order, 'Cutting', '1')->assertSessionHasNoErrors();
        $this->changeStatus($order, 'cancelled', 'x')->assertSessionHasErrors('status');
        $this->changeStatus($order, 'on_hold', 'Wait');
        $this->changeStatus($order, 'released')->assertSessionHasErrors('status');
        $this->changeStatus($order, 'in_progress')->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $order->refresh()->status->value);
        $this->as('Planner')->get('/work-orders/history?search='.$order->number())->assertOk()->assertSee(['Machine down', 'Wait']);
    }

    public function test_cancelling_requires_a_reason_and_returned_material(): void
    {
        $batch = $this->batch('B1', '300');
        $order = $this->released();
        $this->issue($order, [$batch->id => '210']);
        $this->changeStatus($order, 'on_hold', 'Customer called');

        $this->changeStatus($order, 'cancelled', 'Not needed')->assertSessionHasErrors('status');
        $this->returnMaterial($order, $batch, '211')->assertSessionHasErrorsIn("return-{$batch->id}", 'quantity');
        $this->returnMaterial($order, $batch, '210')->assertSessionHasNoErrors();
        $this->changeStatus($order, 'cancelled')->assertSessionHasErrors('reason');
        $this->changeStatus($order, 'cancelled', 'Not needed')->assertSessionHasNoErrors();

        $this->assertSame('300', $this->usable($this->steel));
        $this->issue($order, [$batch->id => '1'])->assertSessionHasErrorsIn("issue-{$this->steel->id}", 'quantities');
    }

    public function test_list_filters(): void
    {
        $order = $this->draft();
        $late = WorkOrder::factory()->create(['customer_name' => 'Late Ltd', 'due_date' => today()->subDay()]);
        $this->as('Planner');

        foreach (["search={$order->number()}" => $order, 'search=PO-1001' => $order, 'customer=Late Ltd' => $late, 'late=1' => $late, 'due_until='.today()->toDateString() => $late, "product_id={$this->bom->product_id}" => $order] as $query => $expected) {
            $this->get("/work-orders?{$query}")->assertOk()->assertViewHas('orders', fn ($orders): bool => $orders->pluck('id')->all() === [$expected->id]);
        }

        $this->get('/work-orders?status=closed')->assertOk()->assertSee('No work orders found.');
    }

    public function test_roles_are_limited_to_their_own_actions(): void
    {
        $order = $this->released();
        $step = $this->step($order, 'Cutting');
        $routes = [
            'create' => ['post', '/work-orders'],
            'release' => ['post', "/work-orders/{$order->id}/release"],
            'status' => ['patch', "/work-orders/{$order->id}/status"],
            'issue' => ['post', "/work-orders/{$order->id}/materials/{$this->steel->id}/issue"],
            'progress' => ['post', "/work-orders/progress/{$step->id}"],
            'assign' => ['patch', "/work-orders/steps/{$step->id}/assignment"],
            'view' => ['get', "/work-orders/{$order->id}"],
            'bom' => ['put', "/boms/{$this->bom->id}"],
        ];
        $allowed = [
            'Production Manager' => ['create', 'release', 'status', 'issue', 'assign', 'view', 'bom'],
            'Planner' => ['create', 'view'],
            'Supervisor' => ['issue', 'progress', 'assign', 'view'],
            'Operator' => [],
            'Inspector' => ['view'],
            'Quality Manager' => ['view'],
            'Administrator' => [],
        ];

        foreach ($allowed as $role => $actions) {
            foreach ($routes as $action => [$method, $uri]) {
                $status = $this->as($role)->{$method}($uri)->status();
                $this->assertSame(in_array($action, $actions, true), $status !== 403, "{$role}: {$action} gave {$status}");
            }
        }
    }

    public function test_every_screen_opens_for_a_released_order(): void
    {
        $order = $this->released();
        $this->as('Supervisor');

        foreach (['/work-orders', '/work-orders/history', '/work-orders/material-issue', '/work-orders/progress', "/work-orders/{$order->id}", "/work-orders/{$order->id}/materials", "/work-orders/progress/{$this->step($order, 'Cutting')->id}", '/dashboard'] as $page) {
            $this->get($page)->assertOk()->assertSee('Steel Bracket');
        }

        $this->as('Production Manager')->get('/work-orders/create')->assertOk()->assertSee('SB-10');
    }
}
