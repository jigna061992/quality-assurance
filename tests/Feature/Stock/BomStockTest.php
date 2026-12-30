<?php

namespace Tests\Feature\Stock;

use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Item;
use App\Models\MaterialBatch;
use App\Models\MaterialRequest;
use App\Services\BOMCalculationService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BomStockTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * 150 kg accepted and 60 kg expired.
     */
    private function steel(): Item
    {
        $steel = Item::factory()->create(['code' => 'RM-STEEL-001', 'name' => 'Steel Sheet', 'minimum_stock' => '20']);
        MaterialBatch::factory()->for($steel)->create(['received_quantity' => '150']);
        MaterialBatch::factory()->for($steel)->create(['received_quantity' => '60', 'quality_status' => 'expired']);

        return $steel;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function line(Item $item, array $overrides = []): array
    {
        return ['item_id' => $item->id, 'quantity' => '0.4', 'unit' => 'kg', 'wastage_percent' => '0', ...$overrides];
    }

    public function test_shortage_is_worked_out_for_the_planned_quantity(): void
    {
        $steel = $this->steel();

        $this->actingAs($this->userWithRole('Production Manager'))
            ->postJson('/api/v1/bom-stock-check', ['base_quantity' => '1', 'planned_quantity' => '525', 'lines' => [$this->line($steel)]])
            ->assertOk()
            ->assertExactJson(['data' => [$steel->id => [
                'item' => 'RM-STEEL-001 – Steel Sheet', 'unit' => 'kg', 'on_hand' => '210', 'usable' => '150', 'pending' => '0', 'expired' => '60',
                'blocked' => '0', 'minimum' => '20', 'required' => '210', 'shortage' => '60', 'status' => 'low', 'status_label' => 'Low Stock',
                'message' => 'Insufficient Material Stock: 60 kg required.',
            ]]]);
    }

    public function test_lines_of_the_same_material_are_added_in_the_unit_of_the_item(): void
    {
        $steel = $this->steel();
        $lines = [$this->line($steel, ['quantity' => '100']), $this->line($steel, ['quantity' => '50000', 'unit' => 'g', 'wastage_percent' => '10'])];
        $bom = Bom::factory()->active()->create(['base_quantity' => '1']);
        collect($lines)->each(fn (array $line) => BomItem::factory()->for($bom)->create($line));

        $required = $this->actingAs($this->userWithRole('Planner'))
            ->postJson('/api/v1/bom-stock-check', ['base_quantity' => '1', 'lines' => $lines])->assertOk()->json("data.{$steel->id}.required");

        $this->assertSame('155', $required);
        $this->assertSame($required, app(BOMCalculationService::class)->calculate($bom, '1')['totals'][0]['required_quantity']);
    }

    #[TestWith(['accepted', 'sufficient'])]
    #[TestWith(['pending', 'quality_hold'])]
    #[TestWith(['rejected', 'quality_hold'])]
    #[TestWith(['expired', 'expired'])]
    #[TestWith([null, 'no_stock'])]
    public function test_status_explains_why_material_is_missing(?string $batchStatus, string $expected): void
    {
        $item = Item::factory()->create();

        if ($batchStatus !== null) {
            MaterialBatch::factory()->for($item)->create(['quality_status' => $batchStatus]);
        }

        $this->actingAs($this->userWithRole('Planner'))
            ->postJson('/api/v1/bom-stock-check', ['base_quantity' => '1', 'lines' => [$this->line($item)]])
            ->assertJsonPath("data.{$item->id}.status", $expected);
    }

    public function test_incomplete_lines_still_show_stock_and_bad_input_is_rejected(): void
    {
        $steel = $this->steel();
        $this->actingAs($this->userWithRole('Planner'));

        $this->postJson('/api/v1/bom-stock-check', ['lines' => [$this->line($steel, ['quantity' => null])]])
            ->assertJsonPath("data.{$steel->id}.usable", '150')->assertJsonPath("data.{$steel->id}.required", null);
        $this->postJson('/api/v1/bom-stock-check', ['lines' => [$this->line($steel, ['quantity' => '-1'])]])->assertJsonValidationErrors('lines.0.quantity');
        $this->actingAs($this->userWithRole('Operator'))->postJson('/api/v1/bom-stock-check', ['lines' => []])->assertForbidden();
    }

    public function test_a_draft_bom_can_be_saved_without_any_stock(): void
    {
        $this->actingAs($this->userWithRole('Production Manager'));
        $input = [
            'product_id' => Item::factory()->product()->create()->id, 'base_quantity' => '1', 'unit' => 'piece', 'effective_date' => '2026-01-01',
            'materials' => [$this->line(Item::factory()->create(), ['quantity' => '500'])],
        ];

        $this->postJson('/api/v1/boms', $input)->assertCreated();
        $input['materials'][0]['item_id'] = Item::factory()->inactive()->create()->id;
        $this->postJson('/api/v1/boms', $input)->assertUnprocessable();
        $this->assertDatabaseCount('stock_entries', 0);
    }

    public function test_bom_form_shows_stock_only_to_users_who_may_see_it(): void
    {
        $this->actingAs($this->userWithRole('Production Manager'))->get('/boms/create')->assertOk()
            ->assertSee(['data-stock-panel', 'data-planned-quantity', 'data-request-modal'], false);

        $editor = $this->userWithRole('Operator');
        $editor->givePermissionTo('boms.create');
        $this->actingAs($editor)->get('/boms/create')->assertOk()
            ->assertDontSee('data-stock-panel', false)->assertDontSee('data-request-modal', false);
    }

    public function test_a_request_does_not_change_stock_until_a_delivery_is_received(): void
    {
        $steel = $this->steel();
        $bom = Bom::factory()->create();
        $manager = $this->userWithRole('Production Manager');
        $input = ['item_id' => $steel->id, 'required_quantity' => '210', 'required_date' => today()->addWeek()->toDateString(), 'bom_id' => $bom->id, 'reason' => 'Order 525 brackets', 'status' => 'pending', 'shortage_quantity' => '9999'];

        $this->actingAs($manager)->postJson('/material-requests', $input)->assertCreated()->assertJsonPath('data.number', 'MR-00001');

        $request = MaterialRequest::sole();
        $this->assertSame(['150.000000', '60.000000', $manager->id, 'pending'], [$request->accepted_stock, $request->shortage_quantity, $request->requested_by, $request->status->value]);
        $this->assertSame('150.000000', Item::withStockLevels()->findOrFail($steel->id)->stock_usable);

        $receive = fn (string $number, string $quantity) => $this->post('/stock/receive', [
            'submission_key' => (string) Str::uuid(), 'item_id' => $steel->id, 'material_request_id' => $request->id, 'batch_number' => $number,
            'received_quantity' => $quantity, 'received_date' => today()->toDateString(), 'quality_status' => 'pending',
        ]);
        $receive('N0', '60')->assertSessionHasErrors('material_request_id');
        $this->patch("/material-requests/{$request->id}/status", ['status' => 'received'])->assertSessionHasErrors('status');
        $this->patch("/material-requests/{$request->id}/status", ['status' => 'approved'])->assertSessionHasNoErrors();
        $this->get("/stock/receive?material_request_id={$request->id}")->assertOk()->assertSee('MR-00001');

        $receive('N1', '20')->assertSessionHasNoErrors();
        $this->assertSame('partially_received', $request->refresh()->status->value);
        $receive('N2', '40')->assertSessionHasNoErrors();
        $this->assertSame('received', $request->refresh()->status->value);
        $this->get("/material-requests/{$request->id}")->assertOk()->assertSee(['N1', 'N2', '60 kg']);
        $this->get('/material-requests')->assertOk()->assertSee('MR-00001');
    }

    public function test_request_validation_and_permissions(): void
    {
        $this->actingAs($this->userWithRole('Production Manager'));
        $this->get('/material-requests/create')->assertOk();
        $this->post('/material-requests', ['item_id' => Item::factory()->inactive()->create()->id, 'required_quantity' => '0', 'required_date' => '2001-01-01', 'status' => 'approved'])
            ->assertSessionHasErrors(['item_id', 'required_quantity', 'required_date', 'reason', 'status']);

        foreach (['Planner', 'Supervisor', 'Inspector', 'Quality Manager'] as $role) {
            $this->actingAs($this->userWithRole($role));
            $this->get('/material-requests/create')->assertForbidden();
            $this->postJson('/material-requests')->assertForbidden();
        }

        $request = MaterialRequest::factory()->create();
        $this->actingAs($this->userWithRole('Planner'))->patch("/material-requests/{$request->id}/status", ['status' => 'approved'])->assertSessionHasErrors('status');
        $this->assertDatabaseCount('material_requests', 1);
    }
}
