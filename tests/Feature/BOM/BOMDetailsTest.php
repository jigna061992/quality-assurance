<?php

namespace Tests\Feature\BOM;

use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Item;
use App\Models\Machine;
use App\Models\Process;
use App\Models\RoutingStep;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class BOMDetailsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_page_shows_the_header_materials_routing_and_inspections(): void
    {
        $product = Item::factory()->product()->create(['code' => 'SB-77', 'name' => 'Wall Bracket']);
        $bom = Bom::factory()->active()->for($product, 'product')->create(['version' => 3, 'base_quantity' => '12.5', 'unit' => 'piece', 'effective_date' => '2026-03-04']);
        $machine = Machine::factory()->create(['code' => 'M-01', 'name' => 'Welder']);
        $type = $machine->machineType;
        $process = Process::factory()->create(['inspection_notes' => 'Check the weld seam.']);
        $weld = RoutingStep::factory()->for($bom)->create(['step_number' => 20, 'process_id' => $process->id, 'process_name' => 'Welding', 'machine_group_id' => $type->machine_group_id, 'machine_type_id' => $type->id, 'machine_id' => $machine->id, 'setup_minutes' => '17.5', 'run_minutes_per_piece' => '2.25', 'inspection_required' => true]);
        RoutingStep::factory()->for($bom)->create(['step_number' => 10, 'process_name' => 'Cutting', 'inspection_required' => false]);
        BomItem::factory()->for($bom)->for(Item::factory()->create(['code' => 'RM-01', 'name' => 'Steel']))->create(['quantity' => '0.4', 'unit' => 'kg', 'wastage_percent' => '5', 'routing_step_id' => null]);
        BomItem::factory()->for($bom)->for(Item::factory()->create(['code' => 'RM-02', 'name' => 'Wire']))->create(['quantity' => '30', 'unit' => 'g', 'wastage_percent' => '0', 'routing_step_id' => $weld->id]);

        $this->actingAs($this->userWithRole('Planner'))->get("/boms/{$bom->id}")->assertOk()
            ->assertSeeInOrder([
                'BOM header', 'BOM-SB-77-V3', 'Wall Bracket', 'SB-77', 'Active', '12.5', 'piece', '04 Mar 2026',
                'BOM summary', 'Total materials', '2', 'Total routing steps', '2', 'Steps with inspection', '1',
                'Material lines', 'Steel', 'RM-01', '0.4', 'kg', '5%', 'Not assigned', 'Wire', 'RM-02', '30', 'g', '0%', '20. Welding',
                'Routing steps', 'Cutting', 'Not required', 'Welding', $type->machineGroup->name, $type->name, 'M-01 – Welder', '17.5', '2.25', 'Required',
                'Quality requirements', 'Welding', 'Check the weld seam.',
            ])
            ->assertSee('Material Calculator')
            ->assertSee('Print BOM')
            ->assertSee(route('boms.index'))
            ->assertDontSee('Edit BOM');
    }

    public function test_each_version_shows_only_its_own_records(): void
    {
        $product = Item::factory()->product()->create();
        $first = Bom::factory()->for($product, 'product')->create(['version' => 1]);
        $second = Bom::factory()->for($product, 'product')->create(['version' => 2]);

        foreach ([[$first, 'Alpha'], [$second, 'Beta']] as [$bom, $name]) {
            BomItem::factory()->for($bom)->for(Item::factory()->create(['name' => "{$name} sheet"]))->create();
            RoutingStep::factory()->for($bom)->create(['process_name' => "{$name} cutting"]);
        }

        $this->actingAs($this->userWithRole('Planner'));
        $this->get("/boms/{$first->id}")->assertSee(['Alpha sheet', 'Alpha cutting'])->assertDontSee('Beta');
        $this->get("/boms/{$second->id}")->assertSee(['Beta sheet', 'Beta cutting'])->assertDontSee('Alpha');
    }

    public function test_empty_sections_say_so_and_only_a_draft_can_be_edited(): void
    {
        $draft = Bom::factory()->create();

        $this->actingAs($this->userWithRole('Production Manager'))->get("/boms/{$draft->id}")->assertOk()
            ->assertSee(['No materials', 'No routing steps', 'No inspection required'])
            ->assertSee(route('boms.edit', $draft))
            ->assertDontSee('boms/calculator?bom_id', false);
        $this->actingAs($this->userWithRole('Planner'))->get("/boms/{$draft->id}")->assertDontSee(route('boms.edit', $draft));
    }

    public function test_list_view_action_opens_the_details(): void
    {
        $bom = Bom::factory()->create();

        $this->actingAs($this->userWithRole('Inspector'))->get('/boms')->assertSeeInOrder([$bom->number(), route('boms.show', $bom), 'View']);
        $this->actingAs($this->userWithRole('Operator'))->get("/boms/{$bom->id}")->assertForbidden();
    }
}
