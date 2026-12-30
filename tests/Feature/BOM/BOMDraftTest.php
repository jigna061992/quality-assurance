<?php

namespace Tests\Feature\BOM;

use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Item;
use App\Models\MachineGroup;
use App\Models\Process;
use App\Models\RoutingStep;
use App\Services\BOMUsageChecker;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BOMDraftTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides  Dot-notation keys.
     * @return array<string, mixed>
     */
    private function payload(Item $product, array $overrides = []): array
    {
        $payload = [
            'product_id' => $product->id,
            'version' => 1,
            'base_quantity' => '1',
            'unit' => 'piece',
            'effective_date' => '2026-01-01',
            'description' => 'Bracket',
            'materials' => [
                ['item_id' => null, 'quantity' => '0.4', 'unit' => 'kg', 'wastage_percent' => '5', 'step_number' => 1],
            ],
            'routing_steps' => [
                ['step_number' => 1, 'process_id' => null, 'machine_group_id' => null, 'setup_minutes' => '10', 'run_minutes_per_piece' => '0.5', 'inspection_required' => '1'],
            ],
        ];

        foreach ($overrides as $key => $value) {
            data_set($payload, $key, $value);
        }

        $payload['materials'][0]['item_id'] ??= Item::factory()->create()->id;

        if ($payload['routing_steps'][0]['process_id'] === null) {
            $process = Process::factory()->withMachineType()->create(['name' => 'Cutting']);
            $payload['routing_steps'][0]['process_id'] = $process->id;
            $payload['routing_steps'][0]['machine_group_id'] ??= $process->machineTypes()->value('machine_group_id');
        }

        return $payload;
    }

    public function test_production_manager_creates_a_draft_with_materials_and_routing(): void
    {
        $user = $this->userWithRole('Production Manager');
        $product = Item::factory()->product()->create();

        $response = $this->actingAs($user)->post('/boms', $this->payload($product, ['status' => 'active']));

        $bom = Bom::sole();
        $response->assertRedirect("/boms/{$bom->id}")->assertSessionHasNoErrors();
        $this->assertDatabaseHas('boms', ['product_id' => $product->id, 'version' => 1, 'status' => 'draft', 'created_by' => $user->id]);
        $this->assertDatabaseHas('routing_steps', ['bom_id' => $bom->id, 'step_number' => 1, 'process_name' => 'Cutting', 'inspection_required' => true]);
        $this->assertDatabaseHas('bom_items', ['bom_id' => $bom->id, 'quantity' => '0.4', 'wastage_percent' => '5', 'routing_step_id' => $bom->routingSteps()->sole()->id]);
        $this->assertDatabaseHas('bom_change_logs', ['bom_id' => $bom->id, 'event_type' => 'created', 'changed_by' => $user->id]);
        $this->actingAs($user)->get("/boms/{$bom->id}")->assertOk()->assertSee('Cutting');
    }

    public function test_planner_cannot_create_a_bom(): void
    {
        $this->actingAs($this->userWithRole('Planner'))
            ->post('/boms', $this->payload(Item::factory()->product()->create()))
            ->assertForbidden();

        $this->assertDatabaseCount('boms', 0);
    }

    public function test_version_defaults_to_the_next_number(): void
    {
        $product = Item::factory()->product()->create();
        Bom::factory()->for($product, 'product')->create(['version' => 4]);

        $this->actingAs($this->userWithRole('Production Manager'))
            ->post('/boms', $this->payload($product, ['version' => null]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('boms', ['product_id' => $product->id, 'version' => 5]);
    }

    public function test_duplicate_product_version_is_rejected(): void
    {
        $product = Item::factory()->product()->create();
        Bom::factory()->for($product, 'product')->create(['version' => 1]);

        $this->actingAs($this->userWithRole('Production Manager'))
            ->post('/boms', $this->payload($product))
            ->assertSessionHasErrors('version');

        $this->assertDatabaseCount('boms', 1);
    }

    /**
     * @return array<string, array{0: string, 1: mixed}>
     */
    public static function invalidInput(): array
    {
        return [
            'zero material quantity' => ['materials.0.quantity', '0'],
            'negative material quantity' => ['materials.0.quantity', '-1'],
            'exponent notation' => ['materials.0.quantity', '1e3'],
            'more decimals than the column holds' => ['materials.0.quantity', '0.0000001'],
            'negative wastage' => ['materials.0.wastage_percent', '-0.01'],
            'unknown material' => ['materials.0.item_id', 999999],
            'unconvertible unit' => ['materials.0.unit', 'litre'],
            'unknown unit' => ['materials.0.unit', 'bushel'],
            'step that is not in the BOM' => ['materials.0.step_number', 9],
            'no materials' => ['materials', []],
            'zero base quantity' => ['base_quantity', '0'],
            'invalid machine group' => ['routing_steps.0.machine_group_id', 999999],
            'missing process' => ['routing_steps.0.process_id', null],
            'unknown process' => ['routing_steps.0.process_id', 999999],
            'negative setup minutes' => ['routing_steps.0.setup_minutes', '-1'],
            'negative run minutes' => ['routing_steps.0.run_minutes_per_piece', '-1'],
            'negative batch minutes' => ['routing_steps.0.batch_minutes', '-1'],
        ];
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected_and_nothing_is_saved(string $field, mixed $value): void
    {
        $payload = $this->payload(Item::factory()->product()->create());
        data_set($payload, $field, $value);

        $this->actingAs($this->userWithRole('Production Manager'))
            ->post('/boms', $payload)
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('boms', 0);
    }

    public function test_duplicate_step_numbers_are_rejected(): void
    {
        $payload = $this->payload(Item::factory()->product()->create());
        $payload['routing_steps'][] = $payload['routing_steps'][0];

        $this->actingAs($this->userWithRole('Production Manager'))
            ->post('/boms', $payload)
            ->assertSessionHasErrors('routing_steps.1.step_number');
    }

    public function test_inactive_material_and_machine_group_are_rejected(): void
    {
        $payload = $this->payload(Item::factory()->product()->create(), [
            'materials.0.item_id' => Item::factory()->inactive()->create()->id,
            'routing_steps.0.machine_group_id' => MachineGroup::factory()->inactive()->create()->id,
        ]);

        $this->actingAs($this->userWithRole('Production Manager'))
            ->post('/boms', $payload)
            ->assertSessionHasErrors(['materials.0.item_id', 'routing_steps.0.machine_group_id']);
    }

    public function test_product_cannot_contain_itself(): void
    {
        $product = Item::factory()->product()->create();

        $this->actingAs($this->userWithRole('Production Manager'))
            ->post('/boms', $this->payload($product, ['materials.0.item_id' => $product->id, 'materials.0.unit' => 'piece']))
            ->assertSessionHasErrors(['materials.0.item_id' => "Circular BOM: {$product->code} cannot contain itself."]);
    }

    public function test_indirect_circular_bom_is_rejected(): void
    {
        [$product, $middle, $bottom] = Item::factory()->product()->count(3)->create();
        BomItem::factory()->for(Bom::factory()->active()->for($middle, 'product'))->for($bottom)->create(['unit' => 'piece']);
        BomItem::factory()->for(Bom::factory()->active()->for($bottom, 'product'))->for($product)->create(['unit' => 'piece']);

        $this->actingAs($this->userWithRole('Production Manager'))
            ->post('/boms', $this->payload($product, ['materials.0.item_id' => $middle->id, 'materials.0.unit' => 'piece']))
            ->assertSessionHasErrors(['materials.0.item_id' => "Circular BOM: {$middle->code} already contains {$product->code} directly or indirectly."]);

        $this->assertDatabaseMissing('boms', ['product_id' => $product->id]);
    }

    public function test_product_is_accepted_as_material_only_with_an_active_bom(): void
    {
        $user = $this->userWithRole('Production Manager');
        $subassembly = Item::factory()->product()->create();
        $payload = $this->payload(Item::factory()->product()->create(), ['materials.0.item_id' => $subassembly->id, 'materials.0.unit' => 'piece']);

        $this->actingAs($user)->post('/boms', $payload)->assertSessionHasErrors('materials.0.item_id');

        Bom::factory()->active()->for($subassembly, 'product')->create();
        $this->actingAs($user)->post('/boms', $payload)->assertSessionHasNoErrors();
    }

    public function test_draft_update_changes_rows_in_place_and_logs_each_change(): void
    {
        $user = $this->userWithRole('Production Manager');
        $bom = Bom::factory()->create();
        [$cutting, $bending, $welding] = RoutingStep::factory()->for($bom)->count(3)->sequence(
            ['step_number' => 1, 'process_name' => 'Cutting'],
            ['step_number' => 2, 'process_name' => 'Bending'],
            ['step_number' => 3, 'process_name' => 'Welding'],
        )->create();
        $steel = BomItem::factory()->for($bom)->create(['quantity' => '0.4', 'routing_step_id' => $cutting->id]);
        $row = fn (RoutingStep $step, int $number): array => ['id' => $step->id, 'step_number' => $number, 'process_id' => $step->process_id, 'machine_group_id' => $step->machine_group_id, 'setup_minutes' => '10', 'run_minutes_per_piece' => '0.5', 'inspection_required' => '0'];

        $this->actingAs($user)->put("/boms/{$bom->id}", [
            'base_quantity' => '1',
            'unit' => 'piece',
            'effective_date' => '2026-01-01',
            'routing_steps' => [$row($bending, 1), $row($cutting, 2)],
            'materials' => [['id' => $steel->id, 'item_id' => $steel->item_id, 'quantity' => '0.5', 'unit' => 'kg', 'wastage_percent' => '0', 'step_number' => 2]],
        ])->assertRedirect("/boms/{$bom->id}")->assertSessionHasNoErrors();

        $this->assertSame([1 => 'Bending', 2 => 'Cutting'], $bom->routingSteps()->pluck('process_name', 'step_number')->all());
        $this->assertModelMissing($welding);
        $this->assertDatabaseHas('bom_items', ['id' => $steel->id, 'quantity' => '0.5', 'routing_step_id' => $cutting->id]);
        $this->assertDatabaseHas('bom_change_logs', ['event_type' => 'material_updated', 'field_name' => 'quantity', 'old_value' => '0.400000', 'new_value' => '0.500000', 'changed_by' => $user->id]);
        $this->assertDatabaseHas('bom_change_logs', ['event_type' => 'routing_step_removed', 'old_value' => '3 Welding']);
        $this->assertDatabaseHas('bom_change_logs', ['event_type' => 'routing_step_updated', 'field_name' => 'step_number', 'old_value' => '1', 'new_value' => '2']);
        $this->assertDatabaseCount('bom_change_logs', 4);
    }

    public function test_row_of_another_bom_cannot_be_updated(): void
    {
        $product = Item::factory()->product()->create();
        $bom = Bom::factory()->for($product, 'product')->create();
        $foreignLine = BomItem::factory()->create(['quantity' => '7']);

        $this->actingAs($this->userWithRole('Production Manager'))
            ->put("/boms/{$bom->id}", $this->payload($product, ['materials.0.id' => $foreignLine->id]))
            ->assertSessionHasErrors('materials.0.id');

        $this->assertDatabaseHas('bom_items', ['id' => $foreignLine->id, 'bom_id' => $foreignLine->bom_id, 'quantity' => '7']);
        $this->assertDatabaseCount('routing_steps', 0);
    }

    public function test_active_bom_cannot_be_edited(): void
    {
        $user = $this->userWithRole('Production Manager');
        $product = Item::factory()->product()->create();
        $bom = Bom::factory()->active()->for($product, 'product')->create();

        $this->actingAs($user)->get("/boms/{$bom->id}/edit")->assertRedirect("/boms/{$bom->id}")->assertSessionHas('error');
        $this->actingAs($user)->putJson("/api/v1/boms/{$bom->id}", $this->payload($product))->assertConflict();

        $this->assertDatabaseCount('bom_items', 0);
    }

    /**
     * Work Orders do not exist yet. This proves the guard their module will switch on.
     */
    public function test_bom_reported_as_used_by_a_work_order_cannot_be_edited(): void
    {
        $this->mock(BOMUsageChecker::class, fn (MockInterface $mock) => $mock->shouldReceive('isReferencedByWorkOrder')->andReturnTrue());
        $product = Item::factory()->product()->create();
        $bom = Bom::factory()->for($product, 'product')->create();

        $this->actingAs($this->userWithRole('Production Manager'))
            ->putJson("/api/v1/boms/{$bom->id}", $this->payload($product))
            ->assertConflict()
            ->assertJsonPath('message', 'This BOM is used by a Work Order and cannot be edited. Create a new version instead.');
    }

    public function test_form_keeps_submitted_rows_after_a_validation_error(): void
    {
        $payload = $this->payload(Item::factory()->product()->create(), ['materials.0.quantity' => '0', 'routing_steps.0.operation_description' => '<b>Laser</b>']);

        $this->actingAs($this->userWithRole('Production Manager'))
            ->from('/boms/create')
            ->followingRedirects()
            ->post('/boms', $payload)
            ->assertOk()
            ->assertSee('The quantity field must be greater than 0.')
            ->assertSee('<b>Laser</b>')
            ->assertDontSee('<b>Laser</b>', false);
    }
}
