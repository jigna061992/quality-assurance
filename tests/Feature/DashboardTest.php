<?php

namespace Tests\Feature;

use App\Enums\BomChangeEvent;
use App\Enums\MachineAvailability;
use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Item;
use App\Models\Machine;
use App\Models\RoutingStep;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function menus(): array
    {
        $items = ['items.raw-materials', 'items.finished-products', 'units.index'];
        $workOrders = ['work-orders.material-issue', 'work-orders.progress', 'work-orders.history'];
        $planning = ['planning.calendar', 'planning.schedule', 'planning.load', 'planning.late-orders'];
        $quality = ['quality.inspection-plans.index', 'quality.pending', 'quality.results', 'quality.defects.index', 'quality.rejection-reports'];
        $stock = ['stock.index', 'stock.batches', 'stock.entries', 'material-requests.index'];
        $reports = ['reports.production', 'reports.material', 'reports.quality', 'quality.rejection-reports'];
        $masters = ['items.index', ...$items, 'machines.index', 'machine-groups.index', 'machine-types.index', 'processes.index'];

        return [
            'Production Manager' => ['Production Manager', ['dashboard', 'items.index', 'items.create', ...array_slice($masters, 1), 'change-history', 'stock.index', 'stock.receive', 'stock.outward', ...array_slice($stock, 1), 'boms.index', 'boms.create', 'boms.calculator', 'bom-routing.index', 'work-orders.index', 'work-orders.create', ...$workOrders, 'machines.index', ...$planning, ...$quality, 'inspection-operations.index', ...$reports, 'profile']],
            'Planner' => ['Planner', ['dashboard', ...$masters, ...$stock, 'boms.index', 'boms.calculator', 'bom-routing.index', 'work-orders.index', 'work-orders.create', ...$workOrders, 'machines.index', ...$planning, ...$quality, ...$reports, 'profile']],
            'Supervisor' => ['Supervisor', ['dashboard', ...$masters, ...$stock, 'boms.index', 'boms.calculator', 'bom-routing.index', 'work-orders.index', ...$workOrders, 'machines.index', ...$planning, ...$quality, ...$reports, 'profile']],
            'Operator' => ['Operator', ['dashboard', 'work-orders.progress', 'profile']],
            'Inspector' => ['Inspector', ['dashboard', ...$stock, 'boms.index', 'bom-routing.index', 'work-orders.index', ...$workOrders, ...$quality, 'inspection-operations.index', ...$reports, 'profile']],
            'Quality Manager' => ['Quality Manager', ['dashboard', ...$masters, ...$stock, 'boms.index', 'bom-routing.index', 'work-orders.index', ...$workOrders, 'machines.index', ...$planning, ...$quality, ...$reports, 'profile']],
            'Administrator' => ['Administrator', ['dashboard', 'users.index', 'users.active', 'users.inactive']],
        ];
    }

    /**
     * @param  list<string>  $routes
     */
    #[DataProvider('menus')]
    public function test_sidebar_lists_only_pages_the_role_can_open(string $role, array $routes): void
    {
        $user = $this->userWithRole($role);

        $links = $this->sidebarLinks($this->actingAs($user)->get('/dashboard')->assertOk());

        $this->assertSame(array_map(fn (string $route): string => route($route), $routes), $links);

        foreach ($links as $link) {
            $this->actingAs($user)->get($link)->assertOk();
        }
    }

    #[TestWith(['/items'])]
    #[TestWith(['/bom-routing'])]
    #[TestWith(['/dashboard'])]
    #[TestWith(['/profile'])]
    public function test_guests_are_redirected_to_login(string $uri): void
    {
        $this->get($uri)->assertRedirect('/login');
    }

    public function test_header_shows_the_signed_in_users_name_and_role(): void
    {
        $user = $this->userWithRole('Planner');
        $user->update(['name' => 'Asha <Rao>']);

        $this->actingAs($user)->get('/dashboard')->assertOk()
            ->assertSee('Welcome Back, Asha <Rao>')
            ->assertSee('Planner');
    }

    public function test_bom_pages_highlight_the_bom_list_in_the_sidebar(): void
    {
        $bom = Bom::factory()->create();

        $response = $this->actingAs($this->userWithRole('Production Manager'))->get("/boms/{$bom->id}/edit")->assertOk();

        $this->assertSame([route('boms.index')], $this->sidebarLinks($response, '[@aria-current="page"]'));
    }

    public function test_master_items_has_submenus_and_opens_the_one_of_the_current_page(): void
    {
        $manager = $this->userWithRole('Production Manager');

        $response = $this->actingAs($manager)->get('/machine-types')->assertOk();
        $links = fn (int $position, string $state = ''): array => $this->sidebarLinks($response, "[ancestor::details[1][not(@data-nav-section)]{$state}[count(ancestor::li/preceding-sibling::li) = {$position}]]");

        $this->assertSame(array_map(route(...), ['items.index', 'items.create', 'items.raw-materials', 'items.finished-products', 'units.index']), $links(0));
        $this->assertSame(array_map(route(...), ['machines.index', 'machine-groups.index', 'machine-types.index']), $links(1, '[@open]'));
        $this->assertSame([], $links(0, '[@open]'));
    }

    public function test_machine_cards_count_active_machines_by_availability(): void
    {
        Machine::factory()->count(2)->create();
        Machine::factory()->create(['availability' => MachineAvailability::Maintenance]);
        Machine::factory()->inactive()->create();

        $this->actingAs($this->userWithRole('Planner'))->get('/dashboard')->assertOk()
            ->assertViewHas('machineCounts', ['available' => 2, 'maintenance' => 1, 'unavailable' => 0])
            ->assertSeeInOrder(['Active machines', '3', 'Available machines', '2']);
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function forbiddenPages(): array
    {
        return [
            'Planner' => ['Planner', ['items.create', 'machines.create', 'processes.create', 'stock.receive', 'stock.outward', 'change-history']],
            'Supervisor' => ['Supervisor', ['items.create', 'work-orders.create']],
            'Operator' => ['Operator', ['items.index', 'bom-routing.index', 'work-orders.index', 'planning.schedule', 'quality.pending', 'stock.index', 'reports.production', 'units.index']],
            'Inspector' => ['Inspector', ['items.index', 'work-orders.create', 'planning.schedule', 'stock.receive']],
            'Quality Manager' => ['Quality Manager', ['work-orders.create', 'stock.receive', 'items.create', 'machines.create']],
        ];
    }

    /**
     * @param  list<string>  $routes
     */
    #[DataProvider('forbiddenPages')]
    public function test_pages_outside_the_role_are_refused(string $role, array $routes): void
    {
        $user = $this->userWithRole($role);

        foreach ($routes as $route) {
            $this->assertSame(403, $this->actingAs($user)->get(route($route))->status(), "{$role} should be refused {$route}");
        }
    }

    public function test_cards_count_boms_and_items(): void
    {
        $product = Item::factory()->product()->create();
        Bom::factory()->active()->for($product, 'product')->create(['version' => 1]);
        Bom::factory()->for($product, 'product')->create(['version' => 2]);
        Item::factory()->count(2)->create();

        $this->actingAs($this->userWithRole('Planner'))->get('/dashboard')->assertOk()
            ->assertViewHas('bomCounts', ['draft' => 1, 'active' => 1, 'inactive' => 0])
            ->assertViewHas('itemCounts', ['material' => 2, 'product' => 1]);
    }

    public function test_product_overview_prefers_the_active_bom_and_lists_its_materials(): void
    {
        $product = Item::factory()->product()->create(['code' => 'SB-10', 'name' => 'Steel Bracket']);
        $steel = Item::factory()->create(['code' => 'RM-001', 'name' => 'Steel']);
        BomItem::factory()->for(Bom::factory()->active()->for($product, 'product')->create(['version' => 1]))->for($steel)->create(['quantity' => '0.4', 'unit' => 'kg']);
        Bom::factory()->for($product, 'product')->create(['version' => 2]);
        $draftOnly = Item::factory()->product()->create(['code' => 'ZZ-1']);
        Bom::factory()->for($draftOnly, 'product')->create(['version' => 3]);
        Item::factory()->product()->create(['code' => 'ZZ-2']);

        $response = $this->actingAs($this->userWithRole('Planner'))->get('/dashboard')->assertOk();

        $response->assertSeeInOrder(['Steel Bracket', 'BOM-SB-10-V1', 'RM-001 – Steel', '0.4', 'kg', 'BOM-ZZ-1-V3', 'No materials', 'ZZ-2', 'No BOM'])
            ->assertDontSee('BOM-SB-10-V2');
    }

    public function test_bom_routing_lists_the_steps_in_order(): void
    {
        $bom = Bom::factory()->create();
        RoutingStep::factory()->for($bom)->create(['step_number' => 20, 'process_name' => 'Welding']);
        RoutingStep::factory()->for($bom)->create(['step_number' => 10, 'process_name' => 'Cutting']);

        $this->actingAs($this->userWithRole('Planner'))->get('/bom-routing')->assertOk()
            ->assertSeeInOrder([$bom->number(), 'Cutting', 'Welding'])
            ->assertSee(route('boms.routing.edit', $bom))->assertDontSee(route('boms.edit', $bom));
        $this->actingAs($this->userWithRole('Supervisor'))->get('/bom-routing')->assertOk()->assertDontSee('Edit routing');
        $this->actingAs($this->userWithRole('Production Manager'))->get('/bom-routing')->assertSee(route('boms.edit', $bom));
    }

    public function test_recent_activities_show_the_latest_bom_changes(): void
    {
        $user = $this->userWithRole('Planner');
        $bom = Bom::factory()->create();
        $bom->recordChange(BomChangeEvent::Created, $user, 'First change');
        $bom->recordChange(BomChangeEvent::Updated, null, 'Second change');

        $this->actingAs($user)->get('/dashboard')->assertOk()
            ->assertSeeInOrder([$bom->number(), 'Second change', 'System', 'First change', $user->name]);
    }

    public function test_operator_does_not_receive_machine_or_bom_data(): void
    {
        Machine::factory()->create();
        Bom::factory()->create()->recordChange(BomChangeEvent::Created, null, 'Confidential change');

        $this->actingAs($this->userWithRole('Operator'))->get('/dashboard')->assertOk()
            ->assertViewHas('machineCounts', null)
            ->assertViewHas('activities', null)
            ->assertDontSee('Confidential change')
            ->assertViewHas('bomCounts', null)
            ->assertViewHas('itemCounts', null)
            ->assertViewHas('products', null)
            ->assertDontSee('Active machines');
    }

    public function test_figures_without_a_data_source_are_marked_as_unavailable(): void
    {
        $this->actingAs($this->userWithRole('Planner'))->get('/dashboard')->assertOk()
            ->assertSeeInOrder(['Machine load today', 'No data yet', 'Rejection percentage', 'No data yet'])
            ->assertSee('No machines are registered yet.')
            ->assertSee('Demo example, not live data');
    }

    public function test_profile_shows_the_users_own_details(): void
    {
        $user = $this->userWithRole('Inspector');
        $other = User::factory()->create();

        $this->actingAs($user)->get('/profile')->assertOk()
            ->assertSee($user->email)
            ->assertSee('Inspector')
            ->assertDontSee($other->email);
    }

    public function test_forbidden_page_keeps_the_dashboard_layout(): void
    {
        $response = $this->actingAs($this->userWithRole('Operator'))->get('/boms')->assertForbidden();

        $this->assertSame([route('dashboard'), route('work-orders.progress'), route('profile')], $this->sidebarLinks($response));
    }

    /**
     * @return list<string>
     */
    private function sidebarLinks(TestResponse $response, string $condition = ''): array
    {
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $links = (new \DOMXPath($document))->query("//aside//nav//a{$condition}");

        return array_map(fn (\DOMElement $link): string => $link->getAttribute('href'), iterator_to_array($links, false));
    }
}
