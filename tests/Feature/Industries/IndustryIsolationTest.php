<?php

namespace Tests\Feature\Industries;

use App\Models\Bom;
use App\Models\CalendarException;
use App\Models\Defect;
use App\Models\Inspection;
use App\Models\InspectionPlan;
use App\Models\Item;
use App\Models\Machine;
use App\Models\MachineGroup;
use App\Models\MachineType;
use App\Models\MaterialBatch;
use App\Models\MaterialRequest;
use App\Models\Process;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderStep;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class IndustryIsolationTest extends IndustryTestCase
{
    /**
     * Both ways, with a role that has every permission: every address with a record in it.
     */
    public function test_records_of_another_industry_cannot_be_reached_by_any_address(): void
    {
        $this->loadSample('engineering');
        $this->loadSample('food');

        foreach (['engineering' => 'food', 'food' => 'engineering'] as $own => $other) {
            $ids = $this->in($other, fn (): array => $this->recordIds());
            $user = $this->demoUser($own, 'Production Manager');
            $user->roles->sole()->syncPermissions(Permission::all());
            $this->actingAs($user->fresh());
            $checked = 0;

            foreach (Route::getRoutes() as $route) {
                $names = $route->parameterNames();

                if ($names === [] || ! in_array('active', $route->gatherMiddleware(), true) || ! isset($ids[$names[0]])) {
                    continue;
                }

                $uri = preg_replace_callback('/\{(\w+)\??\}/', fn (array $match): string => (string) $ids[$match[1]], $route->uri());

                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $status = $this->call($method, $uri)->getStatusCode();
                    // Operators' own pages are 403 for an administrator without the record as well.
                    $this->assertSame(404, $status, "{$own} opens {$method} {$uri} of {$other}");
                    $checked++;
                }
            }

            $this->assertGreaterThan(50, $checked);
        }
    }

    public function test_lists_only_show_the_own_industry(): void
    {
        $this->loadSample('engineering');
        $this->loadSample('food');

        $this->asUser('food', 'Production Manager');
        foreach (['/items', '/stock', '/machines', '/machine-groups', '/machine-types', '/processes', '/quality/defects', '/quality/inspection-plans', '/boms', '/work-orders', '/planning/schedule', '/boms/create', '/work-orders/create', '/stock/receive', '/stock/outward', '/change-history', '/dashboard'] as $page) {
            $this->get($page)->assertOk()->assertDontSee(['Steel', 'CNC', 'Weld', 'Demo Planner', 'planner@example.test']);
        }

        $this->getJson('/api/v1/processes')->assertOk()->assertJsonMissing(['name' => 'Bending'])->assertJsonFragment(['name' => 'Baking']);

        $this->asUser('engineering', 'Production Manager');
        foreach (['/items', '/stock', '/machines', '/processes', '/quality/defects', '/boms', '/work-orders', '/planning/schedule', '/change-history', '/dashboard'] as $page) {
            $this->get($page)->assertOk()->assertDontSee(['Flour', 'Biscuit', 'Baking', 'Oven', 'food@example.test']);
        }
    }

    public function test_ids_of_another_industry_are_refused_in_forms_and_the_api(): void
    {
        $this->loadSample('engineering');
        $this->loadSample('food');
        $steel = $this->in('engineering', fn (): array => $this->recordIds());
        $food = $this->in('food', fn (): array => $this->recordIds());
        $today = today()->toDateString();

        $this->asUser('food', 'Quality Manager');
        $this->post('/quality/defects', ['process_id' => $steel['process']])->assertSessionHasErrors('process_id');
        $this->post('/quality/inspection-plans', ['item_id' => $steel['product']])->assertSessionHasErrors('item_id');

        $this->asUser('food', 'Production Manager');
        $this->post('/stock/outward', ['work_order_id' => $steel['workOrder'], 'item_id' => $steel['item']])->assertSessionHasErrors(['work_order_id', 'item_id']);
        $this->put("/boms/{$steel['bom']}/routing", [])->assertNotFound();
        $this->post('/stock/receive', ['item_id' => $steel['item'], 'batch_number' => 'X', 'received_quantity' => '1', 'received_date' => $today, 'expiry_date' => $today])->assertSessionHasErrors('item_id');
        $this->post('/material-requests', ['item_id' => $steel['item'], 'bom_id' => $steel['bom']])->assertSessionHasErrors(['item_id', 'bom_id']);
        $this->post('/machines', ['machine_type_id' => $steel['machineType']])->assertSessionHasErrors('machine_type_id');
        $this->post('/machine-types', ['machine_group_id' => $steel['machineGroup']])->assertSessionHasErrors('machine_group_id');
        $this->post('/planning/unavailability', ['machine_id' => $steel['machine']])->assertSessionHasErrors('machine_id', null, 'unavailability');
        $this->putJson("/planning/steps/{$food['step']}/slot", ['machine_id' => $steel['machine'], 'start_at' => "{$today}T08:00"])->assertJsonValidationErrors('machine_id');
        $this->post('/work-orders', ['order_type' => 'stock', 'product_id' => $steel['product'], 'order_quantity' => '1', 'start_date' => $today, 'due_date' => $today, 'priority' => 'normal'])->assertSessionHasErrors('product_id');

        $bom = ['product_id' => $food['product'], 'base_quantity' => '1', 'unit' => 'packet', 'effective_date' => $today, 'materials' => [['item_id' => $steel['item'], 'quantity' => '1', 'unit' => 'kg']]];
        $this->postJson('/api/v1/boms', $bom)->assertUnprocessable();
        $this->postJson('/api/v1/boms', [...$bom, 'product_id' => $steel['product']])->assertUnprocessable();
        $this->postJson('/api/v1/boms', [...$bom, 'materials' => [['item_id' => $food['item'], 'quantity' => '1', 'unit' => 'kg']], 'routing_steps' => [['step_number' => 10, 'process_id' => $steel['process'], 'machine_group_id' => $steel['machineGroup']]]])->assertUnprocessable();

        // An industry in the request changes nothing.
        $this->post('/items', ['code' => 'RM-001', 'name' => 'Salt', 'type' => 'material', 'unit' => 'kg', 'status' => 'active', 'industry_template_id' => $this->industry('engineering')->id])->assertSessionHasNoErrors();
        $this->assertSame($this->industry('food')->id, Item::where('code', 'RM-001')->sole()->industry_template_id);
    }

    public function test_an_operator_of_another_industry_cannot_be_assigned(): void
    {
        $this->loadSample('engineering');
        $this->loadSample('food');
        $step = $this->in('food', fn () => WorkOrderStep::first());

        $this->asUser('food', 'Supervisor')->patch("/work-orders/steps/{$step->id}/assignment", ['operator_id' => $this->demoUser('engineering', 'Operator')->id])->assertSessionHasErrors('operator_id');
    }

    public function test_a_user_only_gets_roles_of_the_own_industry(): void
    {
        $this->loadSample('food');
        $ravi = User::factory()->create();
        $foodRole = Role::where(['name' => 'Supervisor', 'industry_template_id' => $this->industry('food')->id])->sole();

        // By name it is always the role of the user's own industry.
        $this->assertSame($ravi->industry_template_id, $ravi->assignRole('Supervisor')->roles->sole()->industry_template_id);

        try {
            $ravi->assignRole($foodRole);
            $this->fail('A role of another industry was assigned.');
        } catch (ValidationException) {
            $this->assertCount(1, $ravi->roles()->get());
        }

        $admin = User::factory()->create()->assignRole('Administrator');
        $this->actingAs($admin)->put("/users/{$ravi->id}/role", ['role_id' => $foodRole->id])->assertSessionHasErrors('role_id');
    }

    public function test_every_administrator_manages_only_the_own_industry(): void
    {
        foreach (['engineering', 'food', 'pharma', 'plastic', 'textile'] as $slug) {
            $this->loadSample($slug);
        }

        foreach (['engineering', 'food', 'pharma', 'plastic', 'textile'] as $slug) {
            $this->flushSession();
            auth()->logout();
            $this->post('/register', [
                'name' => "New {$slug}", 'employee_id' => "NEW-{$slug}", 'email' => "new-{$slug}@example.com", 'phone' => '9876543210', 'password' => 'secret123', 'password_confirmation' => 'secret123',
                'industry_template_id' => $this->industry($slug)->id,
            ])->assertRedirect('/login');
        }

        foreach (['engineering' => 'food', 'food' => 'pharma', 'pharma' => 'plastic', 'plastic' => 'textile', 'textile' => 'engineering'] as $slug => $other) {
            $new = User::where('email', "new-{$slug}@example.com")->sole();
            $stranger = User::where('email', "new-{$other}@example.com")->sole();
            $roleId = Role::where(['name' => 'Operator', 'industry_template_id' => $this->industry($slug)->id])->value('id');

            $this->asUser($slug, 'Administrator');
            $this->get('/users')->assertOk()->assertSee($new->email)->assertDontSee($stranger->email);
            $this->get("/users/{$stranger->id}")->assertNotFound();

            // A stranger still pending: an administrator of the wrong industry can do nothing.
            foreach (['approve', 'reject', 'activate', 'deactivate'] as $action) {
                $this->post("/users/{$stranger->id}/{$action}", ['role_id' => $roleId])->assertNotFound();
            }

            $this->post("/users/{$new->id}/approve", ['role_id' => $roleId])->assertSessionHasNoErrors();
            $new->refresh();
            $this->assertTrue($new->isActive());
            $this->assertSame('Operator', $new->role);
            $this->assertFalse($new->can('boms.view'));
        }
    }

    public function test_only_the_administrator_hands_a_user_over_and_the_old_roles_go(): void
    {
        $this->loadSample('engineering');
        $this->loadSample('food');
        $food = $this->industry('food');
        $order = $this->in('engineering', fn () => WorkOrder::sole());
        $ravi = User::factory()->create()->assignRole('Production Manager');

        $this->actingAs($ravi)->put("/users/{$ravi->id}/industry", ['industry_template_id' => $food->id])->assertForbidden();

        $this->asUser('engineering', 'Administrator')->put("/users/{$ravi->id}/industry", ['industry_template_id' => $ravi->industry_template_id])->assertSessionHasErrors('industry_template_id');
        $this->put("/users/{$ravi->id}/industry", ['industry_template_id' => $food->id])->assertSessionHasNoErrors();
        $ravi = User::findOrFail($ravi->id);
        $this->assertSame([$food->id, null, 'pending', false], [$ravi->industry_template_id, $ravi->role, $ravi->approval_status->value, $ravi->isActive()]);
        $this->assertCount(0, $ravi->roles);
        $this->get("/users/{$ravi->id}")->assertNotFound();
        $this->actingAs($ravi)->get('/work-orders')->assertRedirect('/account/status');

        $roleId = Role::where(['name' => 'Production Manager', 'industry_template_id' => $food->id])->value('id');
        $this->asUser('food', 'Administrator')->post("/users/{$ravi->id}/approve", ['role_id' => $roleId])->assertSessionHasNoErrors();
        $this->actingAs(User::findOrFail($ravi->id));
        $this->get('/work-orders')->assertOk()->assertSee('Batch Order');
        $this->get("/work-orders/{$order->id}")->assertNotFound();
        $this->assertSame($this->industry('engineering')->id, $order->fresh()?->industry_template_id ?? $this->in('engineering', fn () => WorkOrder::sole()->industry_template_id));
    }

    public function test_a_user_without_an_industry_or_with_a_closed_one_gets_nothing(): void
    {
        $user = User::factory()->create()->assignRole('Administrator');
        $user->forceFill(['industry_template_id' => null])->save();
        $this->actingAs($user)->get('/dashboard')->assertRedirect('/account/status');
        $this->assertFalse($user->can('boms.view'));
        $this->assertSame(0, Item::count());

        $user->forceFill(['industry_template_id' => $this->industry('engineering')->id])->save();
        $this->industry('engineering')->update(['is_active' => false]);
        $this->actingAs(User::findOrFail($user->id))->get('/dashboard')->assertForbidden();
        $this->post('/logout')->assertRedirect('/login');
    }

    public function test_the_industry_cannot_be_changed_through_registration_or_other_fields(): void
    {
        $input = ['name' => 'Amit', 'employee_id' => 'A1', 'email' => 'amit@example.com', 'phone' => '9876543210', 'password' => 'secret123', 'password_confirmation' => 'secret123'];
        $this->post('/register', $input)->assertSessionHasErrors('industry_template_id');
        $this->post('/register', [...$input, 'industry_template_id' => [1, 2]])->assertSessionHasErrors('industry_template_id');
        $this->post('/register', [...$input, 'industry_template_id' => 99])->assertSessionHasErrors('industry_template_id');
        $this->assertNotContains('industry_template_id', (new User)->getFillable());
    }

    public function test_the_command_makes_the_administrator_of_an_industry(): void
    {
        $this->artisan('user:create-admin', ['industry' => 'mining'])->assertFailed();
        $this->artisan('user:create-admin', ['industry' => 'food'])
            ->expectsQuestion('Full name', 'Food Admin')->expectsQuestion('Employee ID', 'FA-1')->expectsQuestion('Email address', 'fa@example.com')->expectsQuestion('Phone number', '9876543210')
            ->expectsQuestion('Password (at least 8 characters, with letters and numbers)', 'secret123')->expectsQuestion('Password again', 'secret123')
            ->assertSuccessful();
        $user = User::where('email', 'fa@example.com')->sole();
        $this->assertSame([$this->industry('food')->id, 'Administrator', true], [$user->industry_template_id, $user->role, $user->can('users.manage')]);
    }

    /**
     * One record of every kind, keyed by route parameter.
     *
     * @return array<string, int>
     */
    private function recordIds(): array
    {
        $order = WorkOrder::with(['steps'])->sole();
        $step = $order->steps[0];
        $lot = $order->lots()->create(['item_id' => $order->product_id, 'lot_number' => 'FG-T', 'batch_key' => 'test', 'quantity' => '1', 'production_date' => today()]);
        $entry = $order->productionEntries()->create(['work_order_step_id' => $step->id, 'operator_id' => $step->operator_id, 'started_at' => now(), 'ended_at' => now(), 'accepted_quantity' => '1', 'rework_quantity' => '0', 'rejected_quantity' => '0', 'submission_key' => (string) str()->uuid()]);
        $inspection = Inspection::create(['work_order_id' => $order->id, 'finished_lot_id' => $lot->id, 'status' => 'completed', 'inspected_quantity' => '1', 'accepted_quantity' => '1', 'rework_quantity' => '0', 'rejected_quantity' => '0', 'submission_key' => (string) str()->uuid(), 'inspected_at' => now()]);
        $holiday = CalendarException::create(['type' => 'holiday', 'name' => 'Test', 'start_at' => today()->addYear(), 'end_at' => today()->addYear()->addDay()]);
        $material = Item::where('type', 'material')->orderBy('id')->value('id');
        $request = MaterialRequest::factory()->create(['item_id' => $material]);

        return [
            'bom' => Bom::value('id'), 'item' => $material, 'product' => $order->product_id, 'batch' => MaterialBatch::value('id'), 'materialRequest' => $request->id, 'workOrder' => $order->id,
            'step' => $step->id, 'lot' => $lot->id, 'entry' => $entry->id, 'inspection' => $inspection->id, 'inspectionPlan' => InspectionPlan::value('id'), 'defect' => Defect::value('id'), 'process' => Process::value('id'),
            'machineGroup' => MachineGroup::value('id'), 'machineType' => MachineType::value('id'), 'machine' => Machine::value('id'), 'shift' => Shift::value('id'), 'exception' => $holiday->id,
            'user' => User::ofCurrentIndustry()->value('id'),
        ];
    }
}
