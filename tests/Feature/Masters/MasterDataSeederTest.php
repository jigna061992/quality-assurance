<?php

namespace Tests\Feature\Masters;

use App\Models\MachineGroup;
use App\Models\MachineType;
use App\Models\Process;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MasterDataSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_seeds_the_complete_catalogue_without_physical_machines(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('processes', 25);
        $this->assertDatabaseCount('machine_types', 48);
        $this->assertDatabaseCount('machine_groups', 15);
        $this->assertDatabaseCount('machines', 0);
        $this->assertSame(0, Process::doesntHave('machineTypes')->count());
        $this->assertSame(0, MachineType::doesntHave('processes')->count());
        $this->assertSame(
            ['CNC Fiber Laser Cutting Machine', 'CNC Plasma Cutting Machine', 'CNC Waterjet Cutting Machine'],
            Process::where('name', 'Laser Cutting')->sole()->machineTypes->pluck('name')->all(),
        );
        $this->assertDatabaseHas('processes', ['code' => 'SB-013', 'default_setup_minutes' => 30, 'default_run_minutes_per_piece' => 2.5]);
        $this->assertSame(['SB-020', 'SB-021'], Process::where('is_batch_process', true)->orderBy('code')->pluck('code')->all());
    }

    public function test_seeding_again_keeps_user_changes_and_adds_no_duplicates(): void
    {
        $this->seed(DatabaseSeeder::class);
        $laser = Process::where('code', 'SB-002')->sole();
        $laser->update(['default_setup_minutes' => '60', 'name' => 'Fiber laser cutting']);
        $laser->machineTypes()->detach(MachineType::where('code', 'MT-003')->sole());

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('processes', ['code' => 'SB-002', 'default_setup_minutes' => 60, 'name' => 'Fiber laser cutting']);
        $this->assertSame(['MT-001', 'MT-004'], $laser->machineTypes()->pluck('code')->all());
        $this->assertDatabaseCount('processes', 25);
        $this->assertDatabaseCount('machine_types', 48);
        $this->assertDatabaseCount('machine_groups', 15);
    }

    public function test_earlier_demo_groups_are_reused_but_a_custom_name_is_kept(): void
    {
        $cutting = MachineGroup::factory()->create(['code' => 'CUT', 'name' => 'Cutting']);
        MachineGroup::factory()->create(['code' => 'BEND', 'name' => 'Our bending cell']);

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('machine_groups', ['id' => $cutting->id, 'name' => 'Cutting Machines']);
        $this->assertDatabaseHas('machine_groups', ['code' => 'BEND', 'name' => 'Our bending cell']);
        $this->assertDatabaseCount('machine_groups', 15);
    }
}
