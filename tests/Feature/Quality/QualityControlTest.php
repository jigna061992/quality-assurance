<?php

namespace Tests\Feature\Quality;

use App\Enums\InspectionStatus;
use App\Models\Defect;
use App\Models\FinishedLot;
use App\Models\Inspection;
use App\Models\InspectionPlan;
use App\Models\Item;
use App\Models\Machine;
use App\Models\Process;
use App\Models\StockEntry;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DefectSeeder;
use Database\Seeders\DemoQualitySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\WorkOrders\WorkOrderTestCase;

class QualityControlTest extends WorkOrderTestCase
{
    public function test_a_quality_manager_creates_and_activates_a_plan(): void
    {
        $old = InspectionPlan::sole();
        $input = $this->planInput();
        $this->as('Quality Manager')->get('/quality/inspection-plans/create')->assertOk()->assertSee('Add parameter');
        $this->post('/quality/inspection-plans', $input)->assertSessionHasNoErrors()->assertRedirect('/quality/inspection-plans');

        $plan = InspectionPlan::where('code', 'QP-2')->sole();
        $this->assertSame([['Length', '95.000000', '105.000000', 5], ['Weld Quality', null, null, 1]], $plan->items->map(fn ($line): array => [$line->parameter, $line->minimum, $line->maximum, $line->sample_size])->all());
        $this->assertTrue($plan->isActive());
        $this->assertFalse($old->refresh()->isActive(), 'Only one plan per product is active.');
        $this->get('/quality/inspection-plans')->assertOk()->assertSee(['QP-2', '95 to 105 mm', 'Weld Quality']);

        $this->patch("/quality/inspection-plans/{$old->id}/status")->assertSessionHas('success');
        $this->assertSame([true, false], [$old->refresh()->isActive(), $plan->refresh()->isActive()]);

        $this->get("/quality/inspection-plans/{$plan->id}/edit")->assertOk()->assertSee('Weld Quality');
        $this->put("/quality/inspection-plans/{$plan->id}", [...$input, 'name' => 'Changed', 'items' => [$input['items'][0]]])->assertSessionHasNoErrors();
        $this->assertSame(['Changed', 1], [$plan->refresh()->name, $plan->items()->count()]);
    }

    public function test_plan_lines_are_validated(): void
    {
        $line = ['parameter' => 'Length', 'type' => 'measured', 'unit' => 'mm', 'minimum' => '105', 'maximum' => '95', 'sample_size' => '1'];
        $post = fn (array $items): TestResponse => $this->as('Quality Manager')->post('/quality/inspection-plans', [...$this->planInput(), 'items' => $items]);

        $post([])->assertSessionHasErrors('items');
        $post([$line])->assertSessionHasErrors('items.0.maximum');
        $post([[...$line, 'maximum' => '', 'unit' => '']])->assertSessionHasErrors(['items.0.maximum', 'items.0.unit']);
        $post([[...$line, 'minimum' => 'abc', 'sample_size' => '0']])->assertSessionHasErrors(['items.0.minimum', 'items.0.sample_size']);
        $post([[...$line, 'maximum' => '110'], [...$line, 'maximum' => '110']])->assertSessionHasErrors('items.1.parameter');
        $this->post('/quality/inspection-plans', [...$this->planInput(), 'item_id' => $this->steel->id, 'code' => 'QP-1'])->assertSessionHasErrors(['item_id', 'code']);
        $post([[...$line, 'minimum' => '-0.5', 'maximum' => '0.5']])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('inspection_plans', 2);
    }

    public function test_finished_lots_wait_with_their_plan_and_nothing_enters_stock(): void
    {
        [$order, $a] = $this->producedLots();

        foreach (['Inspector', 'Supervisor', 'Production Manager', 'Quality Manager'] as $role) {
            $this->as($role)->get('/quality/pending')->assertOk()->assertSeeInOrder([$order->number(), 'FG-A', '375', 'QP-1', 'Pending', $order->number(), 'FG-B', '150', 'Pending']);
        }

        $this->assertSame('0', $this->usable($this->bom->product));
        $this->as('Inspector')->get("/quality/lots/{$a->id}/inspect")->assertOk()->assertSee(['Length', 'must be 95 to 105 mm', 'must be Yes', 'Sample 3 (mm)']);

        InspectionPlan::query()->update(['status' => 'inactive']);
        $this->get('/quality/pending')->assertOk()->assertSee('No active plan');
        $this->get("/quality/lots/{$a->id}/inspect")->assertOk()->assertSee('has no active inspection plan');
        $this->inspect($a, '375')->assertSessionHasErrors('inspection_plan_id');
        $this->assertDatabaseCount('inspections', 0);
    }

    public function test_steel_bracket_demo_gives_507_accepted_and_3_4_percent_rejected(): void
    {
        [$order, $a, $b] = $this->producedLots();
        $this->inspect($a, '365', '10')->assertSessionHasNoErrors();
        $this->inspect($b, '142', '8', ['results' => $this->results(['95', '105', '99.5'])])->assertSessionHasNoErrors();

        $product = $this->bom->product;
        $this->assertSame('507', $this->usable($product));
        $entries = StockEntry::where('item_id', $product->id)->orderBy('id')->get();
        $this->assertSame([['365.000000', $order->id, $this->nth(1)->id], ['142.000000', $order->id, $this->nth(2)->id]], $entries->map(fn (StockEntry $entry): array => [$entry->quantity, $entry->work_order_id, $entry->inspection_id])->all());

        foreach (['Quality Manager', 'Production Manager'] as $role) {
            $this->as($role)->get('/quality/rejection-reports')->assertOk()
                ->assertViewHas('totals', ['inspected' => '525', 'accepted' => '507', 'rework' => '0', 'rejected' => '18', 'percent' => '3.4'])
                ->assertSeeInOrder(['525', '507', '18', '3.4%', 'FG-B', '142', '8', 'FG-A', '365', '10']);
        }

        // Everything about FG-B in one place.
        $this->as('Inspector')->get("/work-orders/lots/{$b->id}")->assertOk()
            ->assertSee([$order->number(), 'SB-10', 'FG-B', 'RM-0231', '60 kg', 'Production entries of this lot', 'Welding', $this->nth(2)->number(), 'Porous weld', '142'])->assertDontSee('RM-0228');
        $this->get("/quality/inspections/{$this->nth(2)->id}")->assertOk()->assertSee(['99.5', 'Pass', 'Porous weld', "{$order->number()}-FG-B"])->assertDontSee('(fail)');
        $this->get('/quality/pending')->assertOk()->assertSee('No lots wait for inspection.');
        $this->get("/quality/lots/{$b->id}/inspect")->assertRedirect('/quality/pending');
        $this->inspect($b, '150')->assertSessionHasErrors('accepted_quantity');
    }

    public function test_every_sample_is_checked_against_the_limits(): void
    {
        [, $a] = $this->producedLots();
        $plan = InspectionPlan::sole();

        $this->inspect($a, '375', '0', ['results' => []])->assertSessionHasErrors(array_map(fn ($id): string => "results.{$id}", $plan->items->modelKeys()));
        $this->inspect($a, '375', '0', ['results' => $this->results(['100', 'x', '100'])])->assertSessionHasErrors("results.{$plan->items[0]->id}");
        $this->inspect($a, '375', '0', ['results' => $this->results(['100', '100', '100'], '2')])->assertSessionHasErrors("results.{$plan->items[1]->id}");
        $this->inspect($a, '375', '0', ['results' => [999 => ['100']]])->assertSessionHasErrors('inspection_plan_id');
        $this->inspect($a, '375', '0', ['inspected_at' => now()->addDays(2)->format('Y-m-d\TH:i')])->assertSessionHasErrors('inspected_at');
        $this->assertDatabaseCount('inspections', 0);

        // The limits themselves pass; anything outside fails. Rejecting everything needs no approval.
        $this->inspect($a, '0', '375', ['results' => $this->results(['95', '105', '105.000001'], '0')])->assertSessionHasNoErrors();
        $inspection = Inspection::sole();
        $this->assertSame([true, true, false, false], $inspection->results->pluck('passed')->all());
        $this->assertTrue($inspection->isCompleted());
        $this->get("/quality/inspections/{$inspection->id}")->assertOk()->assertSee(['105.000001 (fail)', 'Fail']);

        // Later changes of the plan do not alter the result.
        $this->as('Quality Manager')->put("/quality/inspection-plans/{$plan->id}", $this->planInput(['code' => 'QP-1', 'items' => [['parameter' => 'Width', 'type' => 'measured', 'unit' => 'cm', 'minimum' => '1', 'maximum' => '2', 'sample_size' => '1']]]))->assertSessionHasNoErrors();
        $this->assertSame(['parameter' => 'Length', 'unit' => 'mm'], $inspection->results()->first()->only(['parameter', 'unit']));
    }

    public function test_accepting_after_a_failed_check_needs_the_quality_manager(): void
    {
        [, $a] = $this->producedLots();
        $failed = ['results' => $this->results(['94.9', '100', '100'])];
        $this->inspect($a, '375', '0', $failed)->assertSessionHasNoErrors()->assertSessionHas('warning');
        $inspection = Inspection::sole();
        $decide = fn (string $role, string $decision, ?string $reason = 'Deviation accepted by the customer'): TestResponse => $this->as($role)->post('/quality/inspections/'.Inspection::max('id').'/decision', ['decision' => $decision, 'reason' => $reason]);

        $this->assertSame([InspectionStatus::AwaitingApproval, '0'], [$inspection->status, $this->usable($this->bom->product)]);
        $this->get('/quality/pending')->assertOk()->assertSee(['Waiting for the Quality Manager', 'Waiting for approval']);
        $this->inspect($a, '375')->assertSessionHasErrors('accepted_quantity');

        foreach (['Inspector', 'Production Manager', 'Supervisor', 'Planner', 'Operator'] as $role) {
            $decide($role, 'approve')->assertForbidden();
        }

        $decide('Quality Manager', 'approve', null)->assertSessionHasErrors('reason');
        $this->get("/quality/inspections/{$inspection->id}")->assertOk()->assertSee('Approve acceptance');
        $this->assertSame('0', $this->usable($this->bom->product));

        $decide('Quality Manager', 'refuse')->assertSessionHasNoErrors();
        $this->assertSame([InspectionStatus::Refused, '0', '375.000000'], [$inspection->refresh()->status, $this->usable($this->bom->product), $a->refresh()->pendingQuantity()]);

        $this->inspect($a, '375', '0', $failed)->assertSessionHasNoErrors();
        $inspection = Inspection::latest('id')->first();
        $decide('Quality Manager', 'approve')->assertSessionHasNoErrors();
        $decide('Quality Manager', 'approve')->assertSessionHasErrors('decision');
        $decide('Quality Manager', 'refuse')->assertSessionHasErrors('decision');
        $inspection->refresh();
        $this->assertSame([InspectionStatus::Completed, $this->user('Quality Manager')->id, 'Deviation accepted by the customer'], [$inspection->status, $inspection->decided_by, $inspection->decision_reason]);
        $this->assertSame('375', $this->usable($this->bom->product));
        $this->assertDatabaseHas('stock_entries', ['inspection_id' => $inspection->id, 'quantity' => '375']);
    }

    public function test_approval_is_refused_when_production_took_the_pieces_back(): void
    {
        [$order, $a] = $this->producedLots();
        $this->inspect($a, '375', '0', ['results' => $this->results(['1', '1', '1'])]);
        $entry = $order->productionEntries()->where('finished_lot_id', $a->id)->sole();
        $this->as('Supervisor')->post("/work-orders/entries/{$entry->id}/reverse", ['reason' => 'Wrong count'])->assertSessionHasNoErrors();

        $this->as('Quality Manager')->post("/quality/inspections/{$this->nth(1)->id}/decision", ['decision' => 'approve', 'reason' => 'Fine'])->assertSessionHasErrors('decision');
        $this->assertSame([InspectionStatus::AwaitingApproval, '0'], [Inspection::sole()->status, $this->usable($this->bom->product)]);
    }

    public function test_rework_is_inspected_again_before_it_is_stock(): void
    {
        [$order, $a] = $this->producedLots();
        $bending = $this->step($order, 'Bending');
        $this->inspect($a, '360', '5', ['rework_quantity' => '10', 'rework_step_id' => null])->assertSessionHasErrors('rework_step_id');
        $this->inspect($a, '360', '5', ['rework_quantity' => '10', 'rework_step_id' => $bending->id])->assertSessionHasNoErrors();
        $this->assertSame('360', $this->usable($this->bom->product));

        $this->progress($order, 'Bending', '10', ['rework_lot_id' => $a->id])->assertSessionHasNoErrors();
        $this->progress($order, 'Welding', '10', ['rework_lot_id' => $a->id])->assertSessionHasNoErrors();
        $this->as('Inspector')->get('/quality/pending')->assertOk()->assertSeeInOrder(['FG-A', '10', 'Inspect again']);
        $this->assertSame('360', $this->usable($this->bom->product));
        $this->inspect($a, '10')->assertSessionHasNoErrors();
        $this->assertSame('370', $this->usable($this->bom->product));
    }

    public function test_a_correction_is_a_new_record_and_moves_stock_by_the_difference(): void
    {
        [$order, $a] = $this->producedLots();
        $this->inspect($a, '365', '10')->assertSessionHasNoErrors();
        $original = Inspection::sole();
        $correct = fn (Inspection $inspection, string $accepted, string $rejected, array $overrides = []): TestResponse => $this->inspect($a, $accepted, $rejected, ['correction_reason' => 'Counted again', ...$overrides], "/quality/inspections/{$inspection->id}/correct");

        $this->as('Inspector')->get("/quality/inspections/{$original->id}/correct")->assertOk()->assertSee(['value="365"', 'value="100"', 'Porous weld', 'Reason for the correction'], false);
        $correct($original, '360', '15', ['correction_reason' => ''])->assertSessionHasErrors('correction_reason');
        $correct($original, '360', '14')->assertSessionHasErrors('accepted_quantity');
        $correct($original, '360', '15')->assertSessionHasNoErrors();

        $second = Inspection::latest('id')->first();
        $this->assertSame([InspectionStatus::Corrected, '365.000000', '10.000000'], [$original->refresh()->status, $original->accepted_quantity, $original->rejected_quantity]);
        $this->assertSame([$original->id, 'Counted again', InspectionStatus::Completed], [$second->corrects_inspection_id, $second->correction_reason, $second->status]);
        $this->assertSame('360', $this->usable($this->bom->product));
        $this->assertDatabaseHas('stock_entries', ['inspection_id' => $second->id, 'quantity' => '-5', 'type' => 'adjusted', 'work_order_id' => $order->id]);
        $correct($original, '370', '5')->assertSessionHasErrors('correction_reason');

        // More accepted pieces; and a failed check waits for approval while the old result still counts.
        $correct($second, '375', '0', ['results' => $this->results(['1', '1', '1'])])->assertSessionHas('warning');
        $this->assertSame('360', $this->usable($this->bom->product));
        $this->as('Quality Manager')->post("/quality/inspections/{$this->nth(3)->id}/decision", ['decision' => 'approve', 'reason' => 'Fine'])->assertSessionHasNoErrors();
        $this->assertSame('375', $this->usable($this->bom->product));
        $this->as('Quality Manager')->get('/quality/rejection-reports')->assertViewHas('totals', ['inspected' => '375', 'accepted' => '375', 'rework' => '0', 'rejected' => '0', 'percent' => '0.0']);
        $this->get("/work-orders/lots/{$a->id}")->assertOk()->assertSee([$this->nth(1)->number(), $this->nth(2)->number(), $this->nth(3)->number(), 'Corrected']);
        $this->get("/quality/inspections/{$original->id}")->assertOk()->assertSee($this->nth(2)->number());

        foreach (['put', 'patch', 'delete'] as $method) {
            $this->as('Inspector')->{$method}("/quality/inspections/{$original->id}")->assertStatus(405);
        }
    }

    public function test_a_correction_cannot_undo_used_stock_or_finished_rework(): void
    {
        [$order, $a, $b] = $this->producedLots();
        $this->inspect($a, '375');
        $batch = $this->bom->product->batches()->sole();
        $this->as('Production Manager')->post("/stock/batches/{$batch->id}/adjust", ['submission_key' => (string) Str::uuid(), 'entry_date' => today()->toDateString(), 'direction' => 'decrease', 'quantity' => '370', 'notes' => 'Sold'])->assertSessionHasNoErrors();
        $this->inspect($a, '300', '75', ['correction_reason' => 'x'], "/quality/inspections/{$this->nth(1)->id}/correct")->assertSessionHasErrors('quantity');

        $this->inspect($b, '140', '0', ['rework_quantity' => '10', 'rework_step_id' => $this->step($order, 'Welding')->id])->assertSessionHasNoErrors();
        $this->progress($order, 'Welding', '10', ['rework_lot_id' => $b->id])->assertSessionHasNoErrors();
        $this->inspect($b, '150', '0', ['correction_reason' => 'x'], "/quality/inspections/{$this->nth(2)->id}/correct")->assertSessionHasErrors('rework_quantity');
        $this->assertSame([2, 'completed'], [Inspection::count(), Inspection::query()->findOrFail($this->nth(2)->id)->status->value]);
        $this->assertSame('145', $this->usable($this->bom->product));
    }

    public function test_photo_evidence_is_private(): void
    {
        Storage::fake('local');
        [, $a, $b] = $this->producedLots();
        // A real one-pixel image, because the test server has no image library.
        $photo = UploadedFile::fake()->createWithContent('weld.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        $this->inspect($a, '365', '10', ['photo' => UploadedFile::fake()->createWithContent('page.html', '<script></script>')])->assertSessionHasErrors('photo');
        $this->inspect($a, '1', '0', ['photo' => $photo])->assertSessionHasErrors('accepted_quantity');
        $this->assertSame([], Storage::allFiles(), 'A refused submission keeps no file.');
        $this->inspect($a, '365', '10', ['photo' => $photo])->assertSessionHasNoErrors();

        $this->get("/quality/inspections/{$this->nth(1)->id}/photo")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->as('Operator')->get("/quality/inspections/{$this->nth(1)->id}/photo")->assertForbidden();
        $this->inspect($b, '150');
        $this->get("/quality/inspections/{$this->nth(2)->id}/photo")->assertNotFound();
    }

    public function test_defects_are_managed_by_the_quality_manager(): void
    {
        $process = Process::factory()->create(['name' => 'Welding']);
        $input = ['code' => 'WLD-09', 'name' => 'Porosity', 'process_id' => $process->id, 'description' => 'Gas in the seam', 'status' => 'active'];
        $this->as('Quality Manager')->get('/quality/defects/create')->assertOk()->assertSee('General');
        $this->post('/quality/defects', $input)->assertSessionHasNoErrors();
        $defect = Defect::where('code', 'WLD-09')->sole();
        $this->post('/quality/defects', $input)->assertSessionHasErrors('code');
        $this->post('/quality/defects', [...$input, 'code' => 'X', 'process_id' => 999])->assertSessionHasErrors('process_id');
        $this->get('/quality/defects?search=Porosity')->assertOk()->assertSee(['WLD-09', 'Welding', 'Gas in the seam'])->assertDontSee('SUR-01');
        $this->put("/quality/defects/{$defect->id}", [...$input, 'name' => 'Pores', 'process_id' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['Pores', null], [$defect->refresh()->name, $defect->process_id]);

        [, $a] = $this->producedLots();
        $reject = fn (array $row): TestResponse => $this->inspect($a, '374', '1', ['defects' => [['defect_id' => $defect->id, 'quantity' => '1', 'reason' => 'Holes', ...$row]]]);
        $this->as('Quality Manager')->patch("/quality/defects/{$defect->id}/status")->assertSessionHas('success');
        $reject([])->assertSessionHasErrors('defects.0.defect_id');
        $this->as('Quality Manager')->patch("/quality/defects/{$defect->id}/status");
        $reject(['defect_id' => ''])->assertSessionHasErrors('defects.0.defect_id');
        $reject(['reason' => ''])->assertSessionHasErrors('defects.0.reason');
        $reject(['quantity' => '-1'])->assertSessionHasErrors('defects.0.quantity');
        $reject([])->assertSessionHasNoErrors();

        $this->as('Quality Manager')->delete("/quality/defects/{$defect->id}")->assertSessionHas('error');
        $this->delete('/quality/defects/'.Defect::where('code', 'SUR-01')->value('id'))->assertSessionHas('success');
        $this->assertDatabaseMissing('defects', ['code' => 'SUR-01']);
    }

    public function test_only_the_quality_manager_changes_plans_and_defects(): void
    {
        $plan = InspectionPlan::sole();
        $defect = Defect::first();

        foreach (['Inspector', 'Production Manager', 'Supervisor', 'Planner', 'Operator'] as $role) {
            $this->as($role);
            $requests = [
                ['get', '/quality/inspection-plans/create'], ['post', '/quality/inspection-plans'], ['get', "/quality/inspection-plans/{$plan->id}/edit"], ['put', "/quality/inspection-plans/{$plan->id}"], ['patch', "/quality/inspection-plans/{$plan->id}/status"],
                ['get', '/quality/defects/create'], ['post', '/quality/defects'], ['get', "/quality/defects/{$defect->id}/edit"], ['put', "/quality/defects/{$defect->id}"], ['patch', "/quality/defects/{$defect->id}/status"], ['delete', "/quality/defects/{$defect->id}"],
            ];

            foreach ($requests as [$method, $uri]) {
                $this->assertSame(403, $this->{$method}($uri)->status(), "{$role}: {$method} {$uri}");
            }
        }

        [, $a] = $this->producedLots();
        $this->inspect($a, '375');

        foreach (['Quality Manager', 'Production Manager', 'Supervisor'] as $role) {
            $this->as($role)->get("/quality/inspections/{$this->nth(1)->id}/correct")->assertForbidden();
            $this->post("/quality/inspections/{$this->nth(1)->id}/correct")->assertForbidden();
            $this->get("/quality/inspections/{$this->nth(1)->id}")->assertOk()->assertDontSee('Correct this result');
        }

        foreach (['pending', 'results', "inspections/{$this->nth(1)->id}", 'inspection-plans', 'defects', 'rejection-reports'] as $page) {
            $this->as('Operator')->get("/quality/{$page}")->assertForbidden();
        }
    }

    public function test_report_filters_by_everything(): void
    {
        $steps = $this->bom->routingSteps()->with('process')->get()->keyBy('process_name');
        [$cutter, $welder, $other] = [
            Machine::factory()->create(['code' => 'M-CUT', 'machine_type_id' => $steps['Cutting']->process->machineTypes()->value('machine_types.id')]),
            Machine::factory()->create(['code' => 'M-WELD', 'machine_type_id' => $steps['Welding']->process->machineTypes()->value('machine_types.id')]),
            Machine::factory()->create(['code' => 'M-OTHER']),
        ];
        $length = Defect::where('code', 'DIM-01')->sole();
        $length->update(['process_id' => $steps['Cutting']->process_id]);
        $weld = Defect::where('code', 'WLD-01')->sole();
        $weld->update(['process_id' => $steps['Welding']->process_id]);
        $surface = Defect::where('code', 'SUR-01')->sole();

        [$order, $a, $b] = $this->producedLots(['Cutting' => $cutter->id, 'Welding' => $welder->id]);
        $row = fn (Defect $defect, string $quantity): array => ['defect_id' => $defect->id, 'quantity' => $quantity, 'reason' => 'Bad'];
        $this->inspect($a, '365', '10', ['defects' => [$row($length, '7'), $row($weld, '3')], 'inspected_at' => now()->subDays(3)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $this->inspect($b, '142', '8', ['defects' => [$row($weld, '6'), $row($surface, '2')]])->assertSessionHasNoErrors();

        $figures = function (array $filters): array {
            $response = $this->as('Quality Manager')->get('/quality/rejection-reports?'.http_build_query($filters))->assertOk();

            return [$response->viewData('totals')['inspected'], $response->viewData('totals')['rejected'], $response->viewData('inspections')->pluck('lot.lot_number')->implode(' ')];
        };

        $this->assertSame(['525', '18', 'FG-B FG-A'], $figures([]));
        $this->assertSame(['150', '8', 'FG-B'], $figures(['date_from' => today()->toDateString()]));
        $this->assertSame(['375', '10', 'FG-A'], $figures(['date_to' => today()->subDay()->toDateString()]));
        $this->assertSame(['375', '10', 'FG-A'], $figures(['lot' => 'fg-a']));
        $this->assertSame(['525', '18', 'FG-B FG-A'], $figures(['product_id' => $this->bom->product_id, 'work_order_id' => $order->id, 'search' => $order->number()]));
        $this->assertSame(['0', '0', ''], $figures(['search' => 'nothing like this']));
        $this->assertSame(['0', '0', ''], $figures(['product_id' => 999]));
        $this->assertSame(['525', '9', 'FG-B FG-A'], $figures(['defect_id' => $weld->id]));
        $this->assertSame(['525', '7', 'FG-A'], $figures(['process' => $steps['Cutting']->process_id]));
        $this->assertSame(['525', '2', 'FG-B'], $figures(['process' => 'general']));
        $this->assertSame(['525', '7', 'FG-A'], $figures(['machine_id' => $cutter->id]));
        $this->assertSame(['525', '11', 'FG-B FG-A'], $figures(['machine_id' => $welder->id]));
        $this->assertSame(['0', '0', ''], $figures(['machine_id' => $other->id]));
        $this->get('/quality/rejection-reports')->assertSee(['Poor Weld Quality', 'M-CUT', 'M-WELD', '1.7%']);
        $this->get('/quality/rejection-reports?date_from=2027-02-01&date_to=2027-01-01')->assertSessionHasErrors('date_to');
    }

    public function test_demo_seeders_prepare_two_pending_lots_once(): void
    {
        Inspection::query()->delete();
        InspectionPlan::query()->delete();
        $this->bom->product->update(['code' => 'OLD-10']);
        $this->steel->update(['code' => 'OLD-1']);
        Defect::query()->delete();
        Defect::create(['code' => 'DEF-001', 'name' => 'Length out of tolerance']);
        Defect::create(['code' => 'DEF-003', 'name' => 'Edited by the user']);

        $this->seed(DatabaseSeeder::class);
        $this->seed(DefectSeeder::class);
        $this->seed(DemoQualitySeeder::class);
        $this->seed(DemoQualitySeeder::class);

        $this->assertSame(['DEF-003', 'DIM-01', 'DIM-02', 'SUR-01', 'WLD-01', 'WLD-02'], Defect::orderBy('code')->pluck('code')->all());
        $this->assertSame(['Incorrect Length', 'Laser Cutting'], [Defect::where('code', 'DIM-01')->sole()->name, Defect::where('code', 'DIM-01')->sole()->process->name]);
        $this->assertSame(['375.000000', '150.000000'], WorkOrder::sole()->lots->pluck('quantity')->all());
        $this->assertSame([2, 1], [FinishedLot::awaitingInspection()->count(), InspectionPlan::active()->count()]);
        $this->assertSame('0', $this->usable(Item::where('code', 'SB-10')->sole()));
    }

    /**
     * 525 finished pieces: FG-A with 375 and FG-B with 150.
     *
     * @param  array<string, int>  $machines  Process => machine id.
     * @return array{0: WorkOrder, 1: FinishedLot, 2: FinishedLot}
     */
    private function producedLots(array $machines = []): array
    {
        [$first, $second] = [$this->batch('RM-0228', '150'), $this->batch('RM-0231', '60')];
        $order = $this->released();
        $this->issue($order, [$first->id => '150', $second->id => '60'])->assertSessionHasNoErrors();

        foreach (['Cutting', 'Bending', 'Welding'] as $process) {
            $this->progress($order, $process, '525', ['machine_id' => $machines[$process] ?? null])->assertSessionHasNoErrors();
        }

        return [$order, $this->lot($order, 'FG-A'), $this->lot($order, 'FG-B')];
    }

    /**
     * The nth submitted inspection; ids do not start at 1 on every database.
     */
    private function nth(int $position): Inspection
    {
        return Inspection::orderBy('id')->skip($position - 1)->firstOrFail();
    }

    /**
     * @param  list<string>  $lengths
     * @return array<int, list<string>>
     */
    private function results(array $lengths, string $weld = '1'): array
    {
        [$length, $quality] = InspectionPlan::active()->sole()->items;

        return [$length->id => $lengths, $quality->id => [$weld]];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function planInput(array $overrides = []): array
    {
        return [
            'code' => 'QP-2', 'name' => 'Final inspection 2', 'item_id' => $this->bom->product_id, 'description' => null, 'status' => 'active',
            'items' => [
                ['parameter' => 'Length', 'type' => 'measured', 'unit' => 'mm', 'minimum' => '95', 'maximum' => '105', 'sample_size' => '5'],
                ['parameter' => 'Weld Quality', 'type' => 'yes_no', 'unit' => 'mm', 'minimum' => '1', 'maximum' => '2', 'sample_size' => '1'],
            ],
            ...$overrides,
        ];
    }
}
