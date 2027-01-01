<?php

namespace Tests\Feature\BOM;

use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Item;
use App\Models\Machine;
use App\Models\MachineType;
use App\Models\Process;
use App\Models\RoutingStep;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PlannerRoutingTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_a_planner_creates_the_routing_of_a_draft_with_existing_master_data(): void
    {
        [$process, $machine] = $this->master();
        $bom = $this->draft();
        $this->actingAs($this->userWithRole('Planner'));

        $this->get("/boms/{$bom->id}")->assertOk()->assertSee(route('boms.routing.edit', $bom))->assertDontSee(route('boms.edit', $bom));
        $this->get("/boms/{$bom->id}/routing")->assertOk()->assertSee($process->name)->assertDontSee(['Add material', 'data-create-process', 'Base quantity']);
        $this->put("/boms/{$bom->id}/routing", ['routing_steps' => [$this->step(10, $process, $machine)], 'base_quantity' => '99', 'materials' => []])
            ->assertSessionHasNoErrors()->assertRedirect("/boms/{$bom->id}");

        $step = $bom->routingSteps()->sole();
        $this->assertSame([10, $process->id, $machine->id], [$step->step_number, $step->process_id, $step->machine_id]);
        $this->assertSame(['1.000000', 1], [$bom->refresh()->base_quantity, $bom->items()->count()], 'Only the routing changes.');
        $this->assertDatabaseHas('bom_change_logs', ['bom_id' => $bom->id, 'event_type' => 'routing_step_added', 'changed_by' => auth()->id()]);
    }

    public function test_a_material_keeps_its_step_when_the_step_is_renumbered(): void
    {
        [$process, $machine] = $this->master();
        $bom = $this->draft();
        $this->actingAs($this->userWithRole('Planner'))->put("/boms/{$bom->id}/routing", ['routing_steps' => [$this->step(10, $process, $machine)]])->assertSessionHasNoErrors();
        $step = $bom->routingSteps()->sole();
        $bom->items()->update(['routing_step_id' => $step->id]);

        $this->put("/boms/{$bom->id}/routing", ['routing_steps' => [$this->step(5, $process, $machine), [...$this->step(20, $process, $machine), 'id' => $step->id]]])->assertSessionHasNoErrors();

        $this->assertSame([$step->id, 20], [$bom->items()->sole()->routing_step_id, $step->refresh()->step_number]);
        $this->assertSame(2, $bom->routingSteps()->count());
    }

    public function test_the_routing_of_an_active_bom_and_wrong_steps_are_refused(): void
    {
        [$process, $machine] = $this->master();
        $bom = $this->draft();
        $active = Bom::factory()->active()->create();
        $foreign = RoutingStep::factory()->create();
        $this->actingAs($this->userWithRole('Planner'));

        $this->from('/boms')->put("/boms/{$active->id}/routing", ['routing_steps' => [$this->step(10, $process, $machine)]])->assertRedirect();
        $this->assertSame(0, $active->routingSteps()->count());
        $this->put("/boms/{$bom->id}/routing", [])->assertSessionHasErrors('routing_steps');
        $this->put("/boms/{$bom->id}/routing", ['routing_steps' => [['step_number' => 10, 'process_id' => 999, 'machine_group_id' => 999]]])->assertSessionHasErrors();
        $this->put("/boms/{$bom->id}/routing", ['routing_steps' => [[...$this->step(10, $process, $machine), 'id' => $foreign->id]]])->assertSessionHasErrors();
        $this->assertSame(0, $bom->routingSteps()->count());
        $this->put("/boms/{$bom->id}")->assertForbidden();
        $this->post('/boms')->assertForbidden();
    }

    public function test_other_roles_cannot_open_the_routing_form(): void
    {
        $bom = $this->draft();

        foreach (['Supervisor', 'Operator', 'Inspector', 'Quality Manager', 'Administrator'] as $role) {
            $this->actingAs($this->userWithRole($role))->get("/boms/{$bom->id}/routing")->assertForbidden();
            $this->put("/boms/{$bom->id}/routing")->assertForbidden();
        }
    }

    private function draft(): Bom
    {
        $bom = Bom::factory()->for(Item::factory()->product(), 'product')->create(['base_quantity' => '1']);
        BomItem::factory()->for($bom)->create(['routing_step_id' => null]);

        return $bom;
    }

    /**
     * @return array{Process, Machine}
     */
    private function master(): array
    {
        $type = MachineType::factory()->create();
        $process = Process::factory()->create();
        $process->machineTypes()->attach($type);

        return [$process, Machine::factory()->for($type)->create()];
    }

    /**
     * @return array<string, mixed>
     */
    private function step(int $number, Process $process, Machine $machine): array
    {
        return ['step_number' => $number, 'process_id' => $process->id, 'machine_group_id' => $machine->machineType->machine_group_id, 'machine_type_id' => $machine->machine_type_id, 'machine_id' => $machine->id];
    }
}
