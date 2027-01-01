<?php

namespace Tests\Feature\BOM;

use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Item;
use App\Models\RoutingStep;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BOMScreensTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['search=BOM-SB-10-V2', ['BOM-SB-10-V2']], 'full number')]
    #[TestWith(['search=SB-10', ['BOM-SB-10-V2', 'BOM-SB-10-V1']], 'product code')]
    #[TestWith(['search=bracket', ['BOM-SB-10-V2', 'BOM-SB-10-V1']], 'product name')]
    #[TestWith(['version=1', ['BOM-HX-5-V1', 'BOM-SB-10-V1']], 'version')]
    #[TestWith(['status=active', ['BOM-SB-10-V2']], 'status')]
    #[TestWith(['search=nothing', []], 'no match')]
    public function test_list_can_be_filtered(string $query, array $expected): void
    {
        $bracket = Item::factory()->product()->create(['code' => 'SB-10', 'name' => 'Steel Bracket']);
        Bom::factory()->for($bracket, 'product')->create(['version' => 1]);
        Bom::factory()->active()->for($bracket, 'product')->create(['version' => 2]);
        Bom::factory()->for(Item::factory()->product()->create(['code' => 'HX-5', 'name' => 'Hinge']), 'product')->create();

        $response = $this->actingAs($this->userWithRole('Planner'))->get("/boms?{$query}")->assertOk();

        $this->assertSame($expected, $response->viewData('boms')->getCollection()->map->number()->all());
    }

    #[TestWith(['Production Manager', true])]
    #[TestWith(['Planner', false])]
    public function test_list_offers_a_new_version_only_to_roles_that_can_create_boms(string $role, bool $isOffered): void
    {
        $bom = Bom::factory()->active()->create(['base_quantity' => '12.5', 'unit' => 'kg']);

        $response = $this->actingAs($this->userWithRole($role))->get('/boms')->assertOk()->assertSeeInOrder([$bom->number(), '12.5', 'kg']);

        $this->assertSame($isOffered, str_contains($response->getContent(), route('boms.versions.store', $bom)));
    }

    public function test_list_filters_by_product(): void
    {
        $bom = Bom::factory()->create();
        Bom::factory()->create();

        $response = $this->actingAs($this->userWithRole('Planner'))->get("/boms?product_id={$bom->product_id}")->assertOk();

        $this->assertSame([$bom->id], $response->viewData('boms')->pluck('id')->all());
    }

    public function test_routing_is_shown_in_step_order(): void
    {
        $bom = Bom::factory()->create();
        RoutingStep::factory()->for($bom)->create(['step_number' => 20, 'process_name' => 'Welding']);
        RoutingStep::factory()->for($bom)->create(['step_number' => 10, 'process_name' => 'Cutting']);

        $this->actingAs($this->userWithRole('Planner'))->get("/boms/{$bom->id}")->assertOk()->assertSeeInOrder(['Cutting', 'Welding']);
    }

    public function test_edit_form_shows_existing_rows(): void
    {
        $line = BomItem::factory()->create(['quantity' => '0.4']);

        $this->actingAs($this->userWithRole('Production Manager'))->get("/boms/{$line->bom_id}/edit")
            ->assertOk()
            ->assertSee('name="materials[0][id]" value="'.$line->id.'"', false)
            ->assertSee('value="0.4"', false);
    }

    public function test_tree_links_a_subassembly_to_its_own_bom(): void
    {
        $subBom = Bom::factory()->active()->create();
        $line = BomItem::factory()->create(['item_id' => $subBom->product_id, 'unit' => 'piece']);
        $user = $this->userWithRole('Inspector');

        $this->actingAs($user)->get("/boms/{$line->bom_id}/tree")->assertOk()->assertSee(route('boms.tree', $subBom));
        $this->actingAs($user)->getJson("/api/v1/boms/{$line->bom_id}/tree")->assertOk()->assertJsonPath('data.children.0.bom_id', $subBom->id);
    }

    public function test_calculator_page_and_api_return_220_5_kg_with_5_percent_wastage(): void
    {
        $line = BomItem::factory()->for(Bom::factory()->active())->create(['quantity' => '0.4', 'wastage_percent' => '5']);
        $user = $this->userWithRole('Planner');

        $this->actingAs($user)->get("/boms/calculator?bom_id={$line->bom_id}&planned_quantity=525")->assertOk()->assertSee('220.5 kg');
        $this->actingAs($user)->postJson("/api/v1/boms/{$line->bom_id}/calculate", ['planned_quantity' => 525])
            ->assertOk()
            ->assertJsonPath('data.totals.0.required_quantity', '220.5');
    }

    public function test_calculator_rejects_invalid_requests(): void
    {
        $draft = Bom::factory()->create();
        $user = $this->userWithRole('Planner');

        $this->actingAs($user)->get("/boms/calculator?bom_id={$draft->id}&planned_quantity=0")
            ->assertRedirect('/boms/calculator')
            ->assertSessionHasErrors(['bom_id' => 'The selected BOM is not active.', 'planned_quantity']);
        $this->actingAs($user)->postJson("/api/v1/boms/{$draft->id}/calculate", ['planned_quantity' => 0])->assertUnprocessable();
        $this->actingAs($user)->postJson("/api/v1/boms/{$draft->id}/calculate", ['planned_quantity' => 5])->assertConflict();
    }

    public function test_demo_seeders_can_run_twice_without_duplicating_or_overwriting(): void
    {
        $this->seed(DatabaseSeeder::class);
        Item::where('code', 'RM-001')->update(['name' => 'Renamed steel']);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('boms', 1);
        $this->assertDatabaseCount('users', 6);
        $this->assertDatabaseHas('items', ['code' => 'RM-001', 'name' => 'Renamed steel']);
        $this->actingAs(User::where('email', 'planner@example.test')->sole())
            ->get('/boms/calculator?bom_id='.Bom::sole()->id.'&planned_quantity=525')
            ->assertSee('210 kg');
    }

    public function test_demo_users_are_not_created_in_production(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('roles', 7 * 5);
    }
}
