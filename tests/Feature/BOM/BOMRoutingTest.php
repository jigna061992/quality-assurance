<?php

namespace Tests\Feature\BOM;

use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Item;
use App\Models\Machine;
use App\Models\MachineGroup;
use App\Models\MachineType;
use App\Models\Process;
use App\Models\RoutingStep;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SteelBracketSampleRoutingSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BOMRoutingTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @param  list<array<string, mixed>>  $steps
     */
    private function createBom(array $steps): TestResponse
    {
        return $this->actingAs($this->userWithRole('Production Manager'))->postJson('/api/v1/boms', [
            'product_id' => Item::factory()->product()->create()->id,
            'base_quantity' => '1',
            'unit' => 'piece',
            'effective_date' => '2026-01-01',
            'materials' => [['item_id' => Item::factory()->create()->id, 'quantity' => '0.4', 'unit' => 'kg']],
            'routing_steps' => $steps,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function step(Process $process, int $number = 10): array
    {
        return ['step_number' => $number, 'process_id' => $process->id, 'machine_group_id' => $process->machineTypes()->value('machine_group_id')];
    }

    /**
     * @return array<string, array{0: list<string>}>
     */
    public static function selections(): array
    {
        return [
            'three processes' => [['SB-002', 'SB-008', 'SB-025']],
            'eight processes' => [['SB-003', 'SB-004', 'SB-008', 'SB-016', 'SB-018', 'SB-019', 'SB-023', 'SB-025']],
        ];
    }

    /**
     * @param  list<string>  $codes
     */
    #[DataProvider('selections')]
    public function test_bom_contains_only_the_selected_processes_in_sequence(array $codes): void
    {
        $this->seed(DatabaseSeeder::class);
        $steps = array_map(fn (string $code, int $position): array => $this->step(Process::where('code', $code)->sole(), ($position + 1) * 10), $codes, array_keys($codes));

        $response = $this->createBom(array_reverse($steps))->assertCreated();

        $saved = RoutingStep::with('process')->where('bom_id', $response->json('data.id'))->orderBy('step_number')->get();
        $this->assertSame($codes, $saved->pluck('process.code')->all());
        $this->assertSame(range(10, count($codes) * 10, 10), $saved->pluck('step_number')->all());
    }

    public function test_default_times_load_from_the_process_and_can_be_overridden_per_bom(): void
    {
        $process = Process::factory()->withMachineType()->create(['name' => 'Laser Cutting', 'default_setup_minutes' => '45', 'default_run_minutes_per_piece' => '1', 'inspection_required' => true]);

        $defaults = $this->createBom([$this->step($process)])->assertCreated();
        $override = $this->createBom([[...$this->step($process), 'setup_minutes' => '20', 'run_minutes_per_piece' => '0', 'inspection_required' => false]])->assertCreated();

        $defaults->assertJsonPath('data.routing_steps.0.process_name', 'Laser Cutting')
            ->assertJsonPath('data.routing_steps.0.setup_minutes', '45.0000')
            ->assertJsonPath('data.routing_steps.0.run_minutes_per_piece', '1.0000')
            ->assertJsonPath('data.routing_steps.0.inspection_required', true);
        $override->assertJsonPath('data.routing_steps.0.setup_minutes', '20.0000')
            ->assertJsonPath('data.routing_steps.0.run_minutes_per_piece', '0.0000')
            ->assertJsonPath('data.routing_steps.0.inspection_required', false);
        $this->assertDatabaseHas('processes', ['id' => $process->id, 'default_setup_minutes' => 45, 'default_run_minutes_per_piece' => 1]);
    }

    public function test_changing_the_process_master_leaves_existing_steps_unchanged(): void
    {
        $process = Process::factory()->withMachineType()->create(['name' => 'Laser Cutting', 'default_setup_minutes' => '45']);
        $bomId = $this->createBom([$this->step($process)])->json('data.id');

        $process->update(['name' => 'Renamed', 'default_setup_minutes' => '99']);

        $this->assertDatabaseHas('routing_steps', ['bom_id' => $bomId, 'process_name' => 'Laser Cutting', 'setup_minutes' => 45]);
    }

    public function test_batch_process_requires_a_batch_time(): void
    {
        $curing = Process::factory()->batch()->withMachineType()->create(['name' => 'Curing']);

        $this->createBom([$this->step($curing)])
            ->assertJsonValidationErrors(['routing_steps.0.batch_minutes' => 'Curing runs in batches: enter its batch time.']);
        $this->createBom([[...$this->step($curing), 'batch_minutes' => '20']])
            ->assertCreated()
            ->assertJsonPath('data.routing_steps.0.batch_minutes', '20.0000');
    }

    public function test_machine_selection_must_be_compatible_with_the_process(): void
    {
        $group = MachineGroup::factory()->create();
        [$laser, $shear] = MachineType::factory()->for($group)->count(2)->create();
        $process = Process::factory()->hasAttached($laser, [], 'machineTypes')->create();
        $laserMachine = Machine::factory()->for($laser)->create();
        $shearMachine = Machine::factory()->for($shear)->create();
        $step = $this->step($process);

        $this->createBom([[...$step, 'machine_group_id' => MachineGroup::factory()->create()->id]])->assertJsonValidationErrors('routing_steps.0.machine_group_id');
        $this->createBom([[...$step, 'machine_type_id' => $shear->id]])->assertJsonValidationErrors('routing_steps.0.machine_type_id');
        $this->createBom([[...$step, 'machine_type_id' => $laser->id, 'machine_id' => $shearMachine->id]])->assertJsonValidationErrors('routing_steps.0.machine_id');
        $this->assertDatabaseCount('boms', 0);

        $this->createBom([[...$step, 'machine_id' => $laserMachine->id]])
            ->assertCreated()
            ->assertJsonPath('data.routing_steps.0.machine_type.id', $laser->id)
            ->assertJsonPath('data.routing_steps.0.machine.id', $laserMachine->id);
    }

    public function test_inactive_records_cannot_be_selected(): void
    {
        $inactiveProcess = Process::factory()->inactive()->withMachineType()->create();
        $inactiveType = Process::factory()->has(MachineType::factory()->inactive(), 'machineTypes')->create();
        $process = Process::factory()->withMachineType()->create();
        $inactiveMachine = Machine::factory()->inactive()->for($process->machineTypes()->sole())->create();

        $this->createBom([$this->step($inactiveProcess)])->assertJsonValidationErrors('routing_steps.0.process_id');
        $this->createBom([$this->step($inactiveType)])->assertJsonValidationErrors('routing_steps.0.machine_group_id');
        $this->createBom([[...$this->step($process), 'machine_id' => $inactiveMachine->id]])->assertJsonValidationErrors('routing_steps.0.machine_id');
    }

    public function test_draft_with_a_process_deactivated_later_cannot_be_activated(): void
    {
        $step = RoutingStep::factory()->for(Bom::factory()->has(BomItem::factory(), 'items'))->create();
        $step->process->update(['status' => 'inactive']);

        $this->actingAs($this->userWithRole('Production Manager'))
            ->postJson("/api/v1/boms/{$step->bom_id}/activate")
            ->assertJsonValidationErrors('routing_steps.0.process_id');
    }

    public function test_active_bom_with_free_text_steps_still_works_and_its_copy_asks_for_a_process(): void
    {
        $user = $this->userWithRole('Production Manager');
        $bom = Bom::factory()->active()->has(BomItem::factory(), 'items')->create();
        RoutingStep::factory()->withoutProcess()->for($bom)->create(['process_name' => 'Old cutting']);

        $this->actingAs($user)->get("/boms/{$bom->id}")->assertOk()->assertSee('Old cutting');
        $this->actingAs($user)->postJson("/api/v1/boms/{$bom->id}/calculate", ['planned_quantity' => '10'])
            ->assertOk()
            ->assertJsonPath('data.production_time.totals.total_minutes', '15');

        $copyId = $this->actingAs($user)->postJson("/api/v1/boms/{$bom->id}/versions")->assertCreated()->json('data.id');
        $this->actingAs($user)->get("/boms/{$copyId}/edit")->assertOk()->assertSee('Previously “Old cutting”');
        $this->actingAs($user)->postJson("/api/v1/boms/{$copyId}/activate")->assertJsonValidationErrors('routing_steps.0.process_id');
    }

    public function test_form_offers_active_processes_and_adds_none_by_itself(): void
    {
        $active = Process::factory()->withMachineType()->create();
        $inactive = Process::factory()->inactive()->withMachineType()->create();

        $response = $this->actingAs($this->userWithRole('Production Manager'))->get('/boms/create')->assertOk();

        $response->assertSee($active->label())->assertDontSee($inactive->code)->assertDontSee('name="routing_steps[0]', false);
    }

    public function test_process_search_omits_an_inactive_process_that_the_bom_still_uses(): void
    {
        $offered = Process::factory()->withMachineType()->create();
        $step = RoutingStep::factory()->create();
        $step->process->update(['status' => 'inactive']);

        $response = $this->actingAs($this->userWithRole('Production Manager'))->get("/boms/{$step->bom_id}/edit")->assertOk();

        $response->assertSee("id=\"process-option-{$offered->id}\"", false)
            ->assertDontSee("id=\"process-option-{$step->process_id}\"", false)
            ->assertSee($step->process->label().' (inactive)');
    }

    public function test_sample_routings_match_the_specification(): void
    {
        $this->seed(SteelBracketSampleRoutingSeeder::class);
        $this->seed(SteelBracketSampleRoutingSeeder::class);

        $routing = fn (string $code): array => Item::where('code', $code)->sole()->boms()->sole()->routingSteps()->pluck('process_name', 'step_number')->all();

        $this->assertSame([10 => 'Laser Cutting', 20 => 'Deburring', 30 => 'Bending', 40 => 'MIG/MAG Welding', 50 => 'Grinding', 60 => 'Final Dimensional Inspection', 70 => 'Packing'], $routing('SB-TYPE-A'));
        $this->assertSame([10 => 'Sheet Shearing', 20 => 'CNC Punching', 30 => 'Bending', 40 => 'Surface Cleaning', 50 => 'Powder Coating', 60 => 'Curing', 70 => 'Final Dimensional Inspection', 80 => 'Packing'], $routing('SB-TYPE-B'));
        $this->assertSame([10 => 'Laser Cutting', 20 => 'Drilling', 30 => 'Tapping', 40 => 'TIG Welding', 50 => 'Weld Finishing', 60 => 'Painting', 70 => 'Final Dimensional Inspection', 80 => 'Packing'], $routing('SB-TYPE-C'));
    }
}
