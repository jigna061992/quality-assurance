<?php

namespace Tests\Feature\Masters;

use App\Models\AuditLog;
use App\Models\Item;
use App\Models\Machine;
use App\Models\MachineType;
use App\Models\Process;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use LogicException;
use Tests\TestCase;

class MasterDetailsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = $this->userWithRole('Production Manager');
        $this->actingAs($this->manager);
    }

    public function test_a_raw_material_has_grade_dimensions_and_specification(): void
    {
        $input = [
            'code' => 'RM-1', 'name' => 'Steel sheet', 'type' => 'material', 'unit' => 'kg', 'status' => 'active', 'category' => 'Metal', 'material_type' => 'Sheet', 'grade' => 'IS 2062',
            'specification' => 'Hot rolled', 'thickness' => '2.5', 'width' => '1250', 'length' => '', 'dimension_unit' => 'mm', 'other_dimensions' => 'Density 7.85',
        ];
        $this->post('/items', $input)->assertSessionHasNoErrors();
        $item = Item::where('code', 'RM-1')->sole();
        $this->get("/items/{$item->id}")->assertOk()->assertSee(['Sheet', 'IS 2062', 'Hot rolled', 'Thickness 2.5 × width 1250 mm', 'Density 7.85']);
        $this->get("/items/{$item->id}/edit")->assertOk()->assertSee('IS 2062');

        $this->put("/items/{$item->id}", [...$input, 'thickness' => '0'])->assertSessionHasErrors('thickness');
        $this->put("/items/{$item->id}", [...$input, 'dimension_unit' => 'mile'])->assertSessionHasErrors('dimension_unit');
        $this->put("/items/{$item->id}", [...$input, 'thickness' => '', 'width' => ''])->assertSessionHasNoErrors();
        $this->assertNull($item->refresh()->dimension_unit);
    }

    public function test_a_machine_has_specifications_and_a_process_a_category(): void
    {
        $type = MachineType::factory()->create();
        $this->post('/machines', ['code' => 'M-1', 'name' => 'Laser', 'machine_type_id' => $type->id, 'availability' => 'available', 'status' => 'active', 'specifications' => 'Bed 3 m'])->assertSessionHasNoErrors();
        $this->get('/machines')->assertSee('Bed 3 m');

        $this->post('/processes', ['code' => 'P-1', 'name' => 'Engraving', 'category' => 'Marking', 'status' => 'active', 'default_setup_minutes' => '5', 'default_run_minutes_per_piece' => '1', 'is_batch_process' => '0', 'inspection_required' => '0', 'machine_type_ids' => [$type->id]])->assertSessionHasNoErrors();
        $this->get('/processes')->assertSee('Marking');
        $this->get('/processes/create')->assertOk()->assertSee('Marking');
        $this->assertSame(['machines:created', 'processes:created', 'processes:machine_types_changed'], AuditLog::whereIn('record_type', ['machines', 'processes'])->whereIn('record_label', ['M-1 – Laser', 'P-1 – Engraving'])->orderBy('id')->get()->map(fn (AuditLog $log): string => "{$log->record_type}:{$log->action}")->all());
    }

    public function test_changes_are_recorded_with_old_and_new_values(): void
    {
        $item = Item::factory()->create(['name' => 'Old name']);
        $item->update(['name' => 'New name', 'updated_by' => $this->manager->id]);
        $item->update(['updated_by' => null]);
        $this->patch("/items/{$item->id}/status");

        $logs = AuditLog::where(['record_type' => 'items', 'record_id' => $item->id])->orderBy('id')->get();
        $this->assertSame(['created', 'updated', 'deactivated'], $logs->pluck('action')->all());
        $this->assertSame([['name' => 'Old name'], ['name' => 'New name'], $this->manager->id], [$logs[1]->old_values, $logs[1]->new_values, $logs[1]->user_id]);
        $this->get('/change-history')->assertOk()->assertSee(['Name: Old name to New name', $this->manager->name]);

        $machine = Machine::factory()->create();
        $this->delete("/machines/{$machine->id}")->assertSessionHas('success');
        $this->assertDatabaseHas('audit_logs', ['record_type' => 'machines', 'record_id' => $machine->id, 'action' => 'deleted']);

        $this->expectException(LogicException::class);
        $logs[0]->delete();
    }

    public function test_the_api_refuses_master_data_from_other_roles(): void
    {
        foreach (['Planner', 'Supervisor', 'Operator', 'Inspector', 'Quality Manager', 'Administrator'] as $role) {
            $this->actingAs($this->userWithRole($role));
            $this->postJson('/api/v1/items', ['code' => 'X'])->assertForbidden();
            $this->postJson('/api/v1/processes', ['code' => 'X'])->assertForbidden();
            $this->get('/change-history')->assertForbidden();
        }

        $this->assertSame([0, 0], [Item::count(), Process::count()]);
    }
}
