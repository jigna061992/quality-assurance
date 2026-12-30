<?php

namespace Tests\Feature\BOM;

use App\Models\Bom;
use App\Models\Item;
use App\Models\Machine;
use App\Models\MachineType;
use App\Models\Process;
use App\Models\RoutingStep;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RoutingProcessCreationTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(MachineType $type, array $overrides = []): array
    {
        return [
            'name' => 'Surface Polishing',
            'code' => 'SB-026',
            'description' => 'Polish visible faces.',
            'status' => 'active',
            'machine_group_id' => $type->machine_group_id,
            'default_machine_type_id' => $type->id,
            'default_setup_minutes' => '12.5',
            'default_run_minutes_per_piece' => '0.75',
            'is_batch_process' => '0',
            'inspection_required' => '1',
            'inspection_notes' => 'Check for scratches.',
            ...$overrides,
        ];
    }

    public function test_new_process_is_stored_with_its_defaults_and_offered_on_other_boms(): void
    {
        $manager = $this->userWithRole('Production Manager');
        $machine = Machine::factory()->create();
        $type = $machine->machineType;

        $response = $this->actingAs($manager)->postJson('/api/v1/processes', $this->input($type, ['default_machine_id' => $machine->id]));

        $response->assertCreated()->assertJson(['data' => [
            'code' => 'SB-026',
            'name' => 'Surface Polishing',
            'default_machine_group_id' => $type->machine_group_id,
            'default_machine_type_id' => $type->id,
            'default_machine_id' => $machine->id,
            'default_setup_minutes' => '12.5000',
            'default_run_minutes_per_piece' => '0.7500',
            'inspection_required' => true,
        ]]);
        $process = Process::sole();
        $this->assertSame('Check for scratches.', $process->inspection_notes);
        $this->assertSame($manager->id, $process->created_by);
        $this->assertSame([$type->id], $process->machineTypes->modelKeys());
        $this->get('/boms/create')->assertOk()->assertSee('SB-026 – Surface Polishing');
        $this->get('/boms/'.Bom::factory()->create()->id.'/edit')->assertOk()->assertSee('SB-026 – Surface Polishing');
    }

    public function test_bom_can_be_saved_with_the_new_process_and_keeps_its_values(): void
    {
        $type = MachineType::factory()->create();
        $this->actingAs($this->userWithRole('Production Manager'));
        $processId = $this->postJson('/api/v1/processes', $this->input($type))->json('data.id');

        $this->postJson('/api/v1/boms', [
            'product_id' => Item::factory()->product()->create()->id,
            'base_quantity' => '1',
            'unit' => 'piece',
            'effective_date' => '2026-01-01',
            'materials' => [['item_id' => Item::factory()->create()->id, 'quantity' => '0.4', 'unit' => 'kg']],
            'routing_steps' => [['step_number' => 10, 'process_id' => $processId, 'machine_group_id' => $type->machine_group_id, 'machine_type_id' => $type->id]],
        ])->assertCreated();
        $before = RoutingStep::sole()->getAttributes();

        $this->put("/processes/{$processId}", [
            ...$this->input($type, ['name' => 'Fine Polishing', 'default_setup_minutes' => '99', 'inspection_required' => '0']),
            'machine_type_ids' => [$type->id],
        ])->assertSessionHasNoErrors();

        $this->assertSame('99.0000', Process::sole()->default_setup_minutes);
        $this->assertSame($before, RoutingStep::sole()->getAttributes());
        $this->assertSame('12.5000', RoutingStep::sole()->setup_minutes);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidInput(): array
    {
        return [
            'no name' => [['name' => ''], 'name'],
            'name differs only in case' => [['name' => 'laser CUTTING'], 'name'],
            'no code' => [['code' => ''], 'code'],
            'duplicate code' => [['code' => 'SB-002'], 'code'],
            'no group' => [['machine_group_id' => ''], 'machine_group_id'],
            'no type' => [['default_machine_type_id' => ''], 'default_machine_type_id'],
            'negative setup time' => [['default_setup_minutes' => '-1'], 'default_setup_minutes'],
            'setup time is text' => [['default_setup_minutes' => 'abc'], 'default_setup_minutes'],
            'run time is zero' => [['default_run_minutes_per_piece' => '0'], 'default_run_minutes_per_piece'],
            'negative run time' => [['default_run_minutes_per_piece' => '-0.5'], 'default_run_minutes_per_piece'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected(array $overrides, string $field): void
    {
        Process::factory()->create(['code' => 'SB-002', 'name' => 'Laser Cutting']);

        $this->actingAs($this->userWithRole('Production Manager'))
            ->postJson('/api/v1/processes', $this->input(MachineType::factory()->create(), $overrides))
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('processes', 1);
    }

    public function test_machine_type_and_machine_must_belong_to_the_selection(): void
    {
        $type = MachineType::factory()->create();
        $other = Machine::factory()->create();
        $inactive = MachineType::factory()->for($type->machineGroup)->create(['status' => 'inactive']);
        $this->actingAs($this->userWithRole('Production Manager'));

        foreach ([$other->machine_type_id, $inactive->id] as $typeId) {
            $this->postJson('/api/v1/processes', $this->input($type, ['default_machine_type_id' => $typeId]))
                ->assertJsonValidationErrors(['default_machine_type_id' => 'belongs to the selected machine group']);
        }

        $this->postJson('/api/v1/processes', $this->input($type, ['default_machine_id' => $other->id]))->assertJsonValidationErrors('default_machine_id');
        $this->assertDatabaseCount('processes', 0);
    }

    public function test_batch_process_may_have_no_run_time(): void
    {
        $input = $this->input(MachineType::factory()->create(), ['is_batch_process' => '1', 'default_run_minutes_per_piece' => '0', 'default_batch_minutes' => '40']);

        $this->actingAs($this->userWithRole('Production Manager'))->postJson('/api/v1/processes', $input)->assertCreated();

        $this->assertSame('40.0000', Process::sole()->default_batch_minutes);
    }

    #[TestWith(['Planner'])]
    #[TestWith(['Supervisor'])]
    #[TestWith(['Operator'])]
    #[TestWith(['Inspector'])]
    #[TestWith(['Quality Manager'])]
    public function test_other_roles_cannot_create_a_process(string $role): void
    {
        $this->actingAs($this->userWithRole($role))
            ->postJson('/api/v1/processes', $this->input(MachineType::factory()->create()))
            ->assertForbidden();

        $this->assertDatabaseCount('processes', 0);
    }

    public function test_bom_editor_without_process_permission_can_select_but_not_create(): void
    {
        $process = Process::factory()->create();
        $editor = $this->userWithRole('Planner');
        $this->actingAs($this->userWithRole('Production Manager'))->get('/boms/create')->assertSee('data-new-process', false)->assertSee('data-create-process', false)->assertSee('data-process-modal', false);

        $editor->givePermissionTo('boms.create');

        $this->actingAs($editor)->get('/boms/create')->assertOk()
            ->assertSee($process->label())
            ->assertDontSee('data-new-process', false)
            ->assertDontSee('data-create-process', false)
            ->assertDontSee('data-process-modal', false);
    }

    public function test_process_suggests_its_default_type_or_else_the_first_compatible_type(): void
    {
        $first = MachineType::factory()->create(['code' => 'A-1']);
        $second = MachineType::factory()->create(['code' => 'B-1']);
        $process = Process::factory()->create();
        $process->machineTypes()->sync([$first->id, $second->id]);
        $this->actingAs($this->userWithRole('Production Manager'));
        $suggested = fn (): mixed => $this->getJson('/api/v1/processes')->json('data.0.default_machine_type_id');

        $this->assertSame($first->id, $suggested());

        $process->update(['default_machine_type_id' => $second->id]);
        $this->assertSame($second->id, $suggested());

        $second->update(['status' => 'inactive']);
        $this->assertSame($first->id, $suggested());
    }

    public function test_process_master_rejects_a_default_type_that_is_not_compatible(): void
    {
        [$compatible, $other] = MachineType::factory()->count(2)->create();
        $process = Process::factory()->create();

        $this->actingAs($this->userWithRole('Production Manager'))
            ->put("/processes/{$process->id}", [...$this->input($compatible, ['default_machine_type_id' => $other->id]), 'machine_type_ids' => [$compatible->id]])
            ->assertSessionHasErrors('default_machine_type_id');
    }
}
