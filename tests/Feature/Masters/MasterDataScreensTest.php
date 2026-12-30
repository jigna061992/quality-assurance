<?php

namespace Tests\Feature\Masters;

use App\Enums\RecordStatus;
use App\Models\Bom;
use App\Models\Machine;
use App\Models\MachineGroup;
use App\Models\MachineType;
use App\Models\Process;
use App\Models\RoutingStep;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class MasterDataScreensTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: bool, 2: bool, 3: bool, 4: bool}>
     */
    public static function roles(): array
    {
        return [
            // role, sees processes, sees machines, manages, sees inspection operations
            'Production Manager' => ['Production Manager', true, true, true, true],
            'Planner' => ['Planner', true, true, false, false],
            'Supervisor' => ['Supervisor', false, true, false, false],
            'Operator' => ['Operator', false, false, false, false],
            'Inspector' => ['Inspector', false, false, false, true],
            'Quality Manager' => ['Quality Manager', false, false, false, false],
        ];
    }

    #[DataProvider('roles')]
    public function test_every_master_endpoint_enforces_the_role_matrix(string $role, bool $processes, bool $machines, bool $manages, bool $inspections): void
    {
        $user = $this->userWithRole($role);
        $type = MachineType::factory()->create();
        $records = [
            'processes' => [Process::factory()->create(), $processes],
            'machine-groups' => [$type->machineGroup, $machines],
            'machine-types' => [$type, $machines],
            'machines' => [Machine::factory()->for($type)->create(), $machines],
        ];
        $endpoints = [['GET', '/inspection-operations', $inspections], ['GET', '/api/v1/processes', $processes]];

        foreach ($records as $uri => [$record, $canView]) {
            // Planners keep the machines, but not the catalogue behind them.
            $canManage = $manages || ($uri === 'machines' && $role === 'Planner');
            array_push(
                $endpoints,
                ['GET', "/{$uri}", $canView],
                ['GET', "/{$uri}/create", $canManage],
                ['POST', "/{$uri}", $canManage],
                ['GET', "/{$uri}/{$record->id}/edit", $canManage],
                ['PUT', "/{$uri}/{$record->id}", $canManage],
                ['PATCH', "/{$uri}/{$record->id}/status", $canManage],
            );
        }

        foreach ($endpoints as [$method, $uri, $allowed]) {
            $status = $this->actingAs($user)->call($method, $uri)->status();

            $this->assertContains($status, $allowed ? [200, 302] : [403], "{$role}: {$method} {$uri}");
        }
    }

    public function test_manager_creates_and_edits_a_process_with_compatible_types(): void
    {
        $user = $this->userWithRole('Production Manager');
        [$laser, $plasma] = MachineType::factory()->count(2)->create();
        $input = ['code' => 'SB-026', 'name' => 'Engraving', 'description' => 'Mark parts.', 'status' => 'active', 'default_setup_minutes' => '5', 'default_run_minutes_per_piece' => '0.25', 'is_batch_process' => '0', 'default_batch_minutes' => '', 'inspection_required' => '0', 'machine_type_ids' => [$laser->id]];

        $this->actingAs($user)->post('/processes', $input)->assertRedirect('/processes')->assertSessionHasNoErrors();
        $process = Process::where('code', 'SB-026')->sole();
        $this->actingAs($user)->put("/processes/{$process->id}", [...$input, 'default_setup_minutes' => '7', 'machine_type_ids' => [$plasma->id]])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('processes', ['id' => $process->id, 'default_setup_minutes' => 7, 'created_by' => $user->id]);
        $this->assertSame([$plasma->id], $process->machineTypes()->pluck('machine_types.id')->all());
    }

    public function test_process_input_is_validated(): void
    {
        $existing = Process::factory()->create();

        $this->actingAs($this->userWithRole('Production Manager'))
            ->post('/processes', ['code' => $existing->code, 'default_setup_minutes' => '-1', 'default_run_minutes_per_piece' => 'x', 'status' => 'gone'])
            ->assertSessionHasErrors(['code', 'name', 'status', 'default_setup_minutes', 'default_run_minutes_per_piece', 'machine_type_ids']);

        $this->assertDatabaseCount('processes', 1);
    }

    public function test_several_factory_machines_can_be_registered_for_one_type(): void
    {
        $user = $this->userWithRole('Production Manager');
        $type = MachineType::factory()->create();

        foreach (['LASER-001', 'LASER-002'] as $code) {
            $this->actingAs($user)->post('/machines', ['code' => $code, 'name' => 'Laser', 'machine_type_id' => $type->id, 'availability' => 'available', 'status' => 'active', 'capacity' => '3', 'capacity_unit' => 'kW'])
                ->assertRedirect('/machines')
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(2, $type->machineGroup->machines()->count());
        $this->actingAs($user)->get('/machines')->assertOk()->assertSeeInOrder(['LASER-001', 'LASER-002']);
    }

    public function test_capacity_needs_a_unit(): void
    {
        $this->actingAs($this->userWithRole('Production Manager'))
            ->post('/machines', ['code' => 'M-1', 'name' => 'Press', 'machine_type_id' => MachineType::factory()->create()->id, 'availability' => 'available', 'status' => 'active', 'capacity' => '3'])
            ->assertSessionHasErrors('capacity_unit');
    }

    public function test_manager_creates_a_group_and_a_type(): void
    {
        $user = $this->userWithRole('Production Manager');

        $this->actingAs($user)->post('/machine-groups', ['code' => 'MARK', 'name' => 'Marking', 'status' => 'active'])->assertRedirect('/machine-groups');
        $group = MachineGroup::where('code', 'MARK')->sole();
        $this->actingAs($user)->post('/machine-types', ['code' => 'MT-049', 'name' => 'Laser marker', 'machine_group_id' => $group->id, 'default_availability' => 'available', 'status' => 'active'])->assertRedirect('/machine-types');

        $this->assertDatabaseHas('machine_types', ['code' => 'MT-049', 'machine_group_id' => $group->id]);
    }

    #[TestWith([Process::class, 'processes'])]
    #[TestWith([MachineGroup::class, 'machine-groups'])]
    #[TestWith([MachineType::class, 'machine-types'])]
    #[TestWith([Machine::class, 'machines'])]
    public function test_status_can_be_toggled(string $model, string $uri): void
    {
        $user = $this->userWithRole('Production Manager');
        $record = $model::factory()->create();

        $this->actingAs($user)->patch("/{$uri}/{$record->id}/status")->assertRedirect();
        $this->assertSame(RecordStatus::Inactive, $record->fresh()->status);

        $this->actingAs($user)->patch("/{$uri}/{$record->id}/status");
        $this->assertSame(RecordStatus::Active, $record->fresh()->status);
    }

    public function test_process_list_can_be_searched_and_filtered(): void
    {
        $laser = Process::factory()->withMachineType()->create(['code' => 'SB-002', 'name' => 'Laser Cutting']);
        Process::factory()->inactive()->withMachineType()->create(['code' => 'SB-008', 'name' => 'Bending']);
        $groupId = $laser->machineTypes()->value('machine_group_id');
        $user = $this->userWithRole('Planner');

        foreach (['search=laser' => ['SB-002'], 'status=inactive' => ['SB-008'], "machine_group_id={$groupId}" => ['SB-002'], '' => ['SB-002', 'SB-008']] as $query => $codes) {
            $response = $this->actingAs($user)->get("/processes?{$query}")->assertOk();
            $this->assertSame($codes, $response->viewData('processes')->pluck('code')->all(), $query);
        }
    }

    public function test_process_api_lists_only_active_selectable_records(): void
    {
        $process = Process::factory()->withMachineType()->create();
        $process->machineTypes()->attach(MachineType::factory()->inactive()->create());
        Process::factory()->inactive()->create();

        $this->actingAs($this->userWithRole('Planner'))->getJson('/api/v1/processes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonCount(1, 'data.0.machine_types')
            ->assertJsonCount(1, 'data.0.machine_groups');
    }

    public function test_inspector_sees_only_inspection_steps_of_active_boms(): void
    {
        $active = Bom::factory()->active()->create();
        RoutingStep::factory()->for($active)->create(['step_number' => 10, 'process_name' => 'Weld check', 'inspection_required' => true]);
        RoutingStep::factory()->for($active)->create(['step_number' => 20, 'process_name' => 'Plain packing']);
        RoutingStep::factory()->create(['process_name' => 'Draft check', 'inspection_required' => true]);

        $this->actingAs($this->userWithRole('Inspector'))->get('/inspection-operations')
            ->assertOk()
            ->assertSee('Weld check')
            ->assertDontSee('Plain packing')
            ->assertDontSee('Draft check');
    }
}
