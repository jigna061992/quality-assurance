<?php

namespace Tests\Feature\Industries;

use App\Models\Item;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\IndustryTemplateSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class DemoModeTest extends IndustryTestCase
{
    public function test_the_buttons_do_not_exist_outside_the_demo(): void
    {
        $this->loadSample('food');
        $this->assertDemoIsClosed();

        // Demo mode by mistake in production changes nothing.
        config(['demo.enabled' => true]);
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->assertDemoIsClosed();
    }

    public function test_a_visitor_chooses_an_industry_and_signs_in_to_a_ready_order(): void
    {
        config(['demo.enabled' => true]);

        $this->get('/login')->assertSee('Choose Industry');
        $this->get('/demo/choose-industry')->assertOk()->assertSee(['Engineering &amp; Auto Parts', 'Food', 'Pharma', 'Plastic', 'Textile'], false);
        $this->post('/demo/choose-industry/food')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/login')->assertSee('production.manager.food@example.test');
        // Twice does not duplicate anything.
        $this->post('/demo/choose-industry/food')->assertRedirect('/login');
        $this->assertSame([1, 4], $this->in('food', fn (): array => [WorkOrder::count(), Item::count()]));
        $this->post('/demo/choose-industry/unknown')->assertNotFound();

        $this->post('/login', ['email' => 'production.manager.food@example.test', 'password' => 'password'])->assertRedirect('/dashboard');
        $this->get('/work-orders')->assertOk()->assertSee('Biscuit');
    }

    public function test_a_signed_in_user_cannot_switch_to_another_industry(): void
    {
        config(['demo.enabled' => true]);
        $this->loadSample('food');

        $this->asUser('food', 'Administrator');
        $this->get('/demo/choose-industry')->assertOk()->assertSee('Biscuit')->assertDontSee('Steel Bracket');
        $this->post('/demo/choose-industry/engineering')->assertForbidden();
        $this->post('/demo/choose-industry/food')->assertRedirect('/dashboard');
        $this->assertSame(0, $this->in('engineering', fn () => WorkOrder::count()));
    }

    public function test_reset_restores_the_original_state_of_the_own_industry_only(): void
    {
        config(['demo.enabled' => true]);
        $this->loadSample('engineering');
        $this->loadSample('food');
        $before = $this->counts();

        $this->asUser('food', 'Administrator')->post('/demo/reset')->assertForbidden();

        $this->asUser('food', 'Production Manager');
        $this->post('/items', ['code' => 'NEW', 'name' => 'Visitor item', 'type' => 'material', 'unit' => 'kg', 'status' => 'active'])->assertSessionHasNoErrors();
        $this->patch('/work-orders/'.WorkOrder::value('id').'/status', ['status' => 'cancelled', 'reason' => 'Test'])->assertSessionHasNoErrors();
        $engineering = $this->snapshot('engineering');
        $users = DB::table('users')->orderBy('id')->get(['id', 'email', 'role', 'password']);

        $this->post('/demo/reset')->assertRedirect('/dashboard')->assertSessionHas('success');

        $this->assertSame($before, $this->counts());
        $this->assertSame('released', WorkOrder::sole()->status->value);
        $this->assertEquals($users, DB::table('users')->orderBy('id')->get(['id', 'email', 'role', 'password']));
        $this->assertEquals($engineering, $this->snapshot('engineering'));
        $this->get('/work-orders')->assertOk()->assertSee('Biscuit');
    }

    public function test_an_industry_with_real_data_is_never_loaded_or_reset(): void
    {
        config(['demo.enabled' => true]);
        $this->loadSample('engineering');
        $this->industry('engineering')->update(['is_demo_enabled' => false]);
        $this->asUser('engineering', 'Production Manager');
        Item::factory()->create(['code' => 'REAL']);
        $before = $this->snapshot('engineering');

        $this->post('/demo/reset')->assertSessionHas('error');
        $this->post('/demo/choose-industry/engineering')->assertRedirect('/dashboard');
        $this->get('/demo/choose-industry')->assertDontSee('Reset Demo');
        $this->assertEquals($before, $this->snapshot('engineering'));
    }

    public function test_the_template_seeder_keeps_changes(): void
    {
        $food = $this->industry('food');
        $food->labels()->where('field_key', 'BOM')->update(['display_label' => 'Recipe']);
        $food->update(['settings' => [...$food->settings, 'units' => ['kg']]]);
        $counts = [DB::table('template_labels')->count(), DB::table('custom_fields')->count(), Role::count()];

        $this->seed(IndustryTemplateSeeder::class);

        $this->assertSame('Recipe', $food->labels()->where('field_key', 'BOM')->value('display_label'));
        $this->assertSame(['kg'], $food->refresh()->setting('units'));
        $this->assertSame($counts, [DB::table('template_labels')->count(), DB::table('custom_fields')->count(), Role::count()]);
    }

    private function assertDemoIsClosed(): void
    {
        $this->asUser('food', 'Administrator');
        $this->get('/dashboard')->assertOk()->assertDontSee('Choose Industry');
        $this->get('/demo/choose-industry')->assertNotFound();
        // The CSRF check, which only production applies in tests, comes before the demo check.
        $this->assertContains($this->post('/demo/choose-industry/food')->getStatusCode(), [404, 419]);
        $this->assertContains($this->post('/demo/reset')->getStatusCode(), [404, 419]);
        auth()->logout();
        $this->get('/login')->assertOk()->assertDontSee('Choose Industry');
        $this->assertSame(1, $this->in('food', fn () => WorkOrder::count()));
        $this->assertSame(7, User::count());
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        return collect(['items', 'boms', 'bom_items', 'routing_steps', 'bom_change_logs', 'work_orders', 'work_order_steps', 'work_order_materials', 'work_order_status_logs', 'material_batches', 'stock_entries', 'machines', 'machine_types', 'machine_groups', 'machine_type_process', 'processes', 'defects', 'inspection_plans', 'inspection_plan_items', 'shifts', 'users', 'roles', 'model_has_roles'])
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(string $slug): array
    {
        return collect(['items', 'boms', 'work_orders', 'material_batches', 'stock_entries', 'machines', 'processes', 'defects', 'inspection_plans', 'shifts'])
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->where('industry_template_id', $this->industry($slug)->id)->orderBy('id')->get()])->all();
    }
}
