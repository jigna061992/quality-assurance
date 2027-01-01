<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\UserAccountService;
use App\Support\Navigation;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use LogicException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $administrator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->administrator = $this->userWithRole('Administrator');
    }

    public function test_an_administrator_approves_ravi_who_then_works_as_supervisor(): void
    {
        $ravi = User::factory()->pending()->create(['name' => 'Ravi', 'employee_id' => 'EMP001']);

        $this->asAdministrator()->get('/users?approval_status=pending')->assertOk()->assertSee(['Ravi', 'EMP001', 'Pending Approval', 'Review']);
        $this->get("/users/{$ravi->id}")->assertOk()->assertSee(['Approve and activate', 'Reject registration', 'What Supervisor can do']);
        $this->post("/users/{$ravi->id}/approve")->assertSessionHasErrors('role_id');
        $this->assertFalse($ravi->refresh()->isActive());

        $this->post("/users/{$ravi->id}/approve", ['role_id' => $this->roleId('Supervisor')])->assertSessionHasNoErrors();
        $ravi = $ravi->fresh();
        $this->assertTrue($ravi->isActive());
        $this->assertSame(['Supervisor', $this->administrator->id], [$ravi->roleName(), $ravi->approved_by]);
        $this->assertNotNull($ravi->approved_at);

        Auth::forgetGuards();
        $this->actingAs($ravi)->get('/dashboard')->assertOk()->assertSee(['Ravi', 'EMP001', 'Supervisor'])->assertDontSee(['Create BOM', 'User Management']);
        $this->get('/work-orders')->assertOk();
        $this->get('/boms/create')->assertForbidden();
        $this->postJson('/api/v1/boms')->assertForbidden();
        $this->get('/users')->assertForbidden();
    }

    public function test_every_role_has_the_access_of_the_scope(): void
    {
        $scope = [
            'Production Manager' => ['items.manage', 'machines.manage', 'machine_groups.manage', 'machine_types.manage', 'processes.manage', 'stock.manage', 'boms.create', 'boms.activate', 'work_orders.create', 'work_orders.release', 'work_orders.close', 'planning.schedule', 'quality.view'],
            'Planner' => ['items.view', 'machines.view', 'processes.view', 'routing.manage', 'boms.view', 'work_orders.create', 'planning.schedule', 'quality.view'],
            'Supervisor' => ['items.view', 'machines.view', 'processes.view', 'stock.view', 'boms.view', 'work_orders.manage_progress', 'work_orders.issue_material', 'planning.view', 'quality.view'],
            'Operator' => ['work_orders.record_progress'],
            'Inspector' => ['boms.view', 'work_orders.view', 'quality.view', 'quality.inspect'],
            'Quality Manager' => ['items.view', 'machines.view', 'processes.view', 'boms.view', 'work_orders.view', 'planning.view', 'quality.view', 'quality.manage_plans', 'quality.approve'],
        ];
        $restricted = [
            'boms.create' => ['Production Manager'],
            'boms.activate' => ['Production Manager'],
            'boms.view' => ['Production Manager', 'Planner', 'Supervisor', 'Inspector', 'Quality Manager'],
            'work_orders.create' => ['Production Manager', 'Planner'],
            'work_orders.release' => ['Production Manager'],
            'work_orders.close' => ['Production Manager'],
            'work_orders.issue_material' => ['Production Manager', 'Supervisor'],
            'items.manage' => ['Production Manager'],
            'machines.manage' => ['Production Manager'],
            'machine_groups.manage' => ['Production Manager'],
            'machine_types.manage' => ['Production Manager'],
            'processes.manage' => ['Production Manager'],
            'stock.manage' => ['Production Manager'],
            'audit.view' => ['Production Manager'],
            'routing.manage' => ['Production Manager', 'Planner'],
            'work_orders.manage_progress' => ['Supervisor'],
            'planning.view' => ['Production Manager', 'Planner', 'Supervisor', 'Quality Manager'],
            'planning.schedule' => ['Production Manager', 'Planner'],
            'quality.inspect' => ['Inspector'],
            'quality.manage_plans' => ['Quality Manager'],
            'quality.approve' => ['Quality Manager'],
            'users.manage' => [],
        ];

        foreach ($scope as $role => $permissions) {
            $user = $this->userWithRole($role);

            foreach ($permissions as $permission) {
                $this->assertTrue($user->can($permission), "{$role} needs {$permission}");
            }

            foreach ($restricted as $permission => $roles) {
                $this->assertSame(in_array($role, $roles, true), $user->can($permission), "{$role}: {$permission}");
            }
        }
    }

    public function test_the_menu_shows_only_the_modules_of_the_role(): void
    {
        $labels = fn (string $role): array => array_column(app(Navigation::class)->sectionsFor($this->userWithRole($role)), 'label');

        $this->assertSame(['Dashboard', 'Work Orders', 'Settings'], $labels('Operator'));
        $this->assertNotContains('Production Planning', $labels('Inspector'));
        $this->assertNotContains('User Management', $labels('Production Manager'));
        $this->assertSame(['Dashboard', 'User Management'], $labels('Administrator'));
    }

    /**
     * Every address of the application, API included, so that a new module cannot be forgotten.
     */
    public function test_the_administrator_opens_only_user_management(): void
    {
        $this->asAdministrator();
        $own = ['dashboard', 'profile', 'logout', 'account.status'];
        $refused = 0;

        foreach (Route::getRoutes() as $route) {
            if (! in_array('active', $route->gatherMiddleware(), true) || in_array($route->getName(), $own, true) || str_starts_with((string) $route->getName(), 'users.') || $route->getName() === 'demo.reset') {
                continue;
            }

            $can = array_filter($route->gatherMiddleware(), fn (mixed $name): bool => is_string($name) && str_starts_with($name, 'can:'));

            if ($can === []) {
                // Checked in the controller, because operators may only open their own steps; see StockOutwardTest.
                $this->assertContains($route->getName(), ['work-orders.progress.create', 'work-orders.progress.store']);
            }

            foreach (array_filter($can, fn (string $name): bool => $this->administrator->can(substr($name, 4))) as $name) {
                $this->fail("The administrator has {$name}, needed for {$route->uri()}.");
            }

            if ($route->parameterNames() === []) {
                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $this->assertSame(403, $this->call($method, $route->uri())->getStatusCode(), "{$method} {$route->uri()}");
                    $refused++;
                }
            }
        }

        $this->assertGreaterThan(50, $refused);

        foreach (['/dashboard', '/users', '/users/active', '/users/inactive', '/profile'] as $page) {
            $this->get($page)->assertOk()->assertDontSee(['Material Stock', 'Work Orders', 'Master Items']);
        }
    }

    public function test_only_the_six_operational_roles_can_be_assigned(): void
    {
        $user = User::factory()->pending()->create();
        $administrator = $this->roleId('Administrator');

        $this->asAdministrator()->get("/users/{$user->id}")->assertOk()->assertSee('Production Manager</option>', false)->assertDontSee('Administrator</option>', false);
        $this->post("/users/{$user->id}/approve", ['role_id' => $administrator])->assertSessionHasErrors('role_id');
        $this->assertFalse($user->refresh()->isActive());

        foreach (['Production Manager', 'Planner', 'Supervisor', 'Operator', 'Inspector', 'Quality Manager'] as $index => $role) {
            $this->call($index === 0 ? 'POST' : 'PUT', "/users/{$user->id}/".($index === 0 ? 'approve' : 'role'), ['role_id' => $this->roleId($role)])->assertSessionHasNoErrors();
            $this->assertSame($role, $user->fresh()->roleName());
        }

        $this->put("/users/{$user->id}/role", ['role_id' => $administrator])->assertSessionHasErrors('role_id');
        $this->expectException(ValidationException::class);
        app(UserAccountService::class)->changeRole($user, Role::findOrFail($administrator), $this->administrator);
    }

    public function test_changes_of_users_are_recorded_and_the_history_cannot_be_changed(): void
    {
        $user = User::factory()->pending()->create();
        $this->asAdministrator()->post("/users/{$user->id}/approve", ['role_id' => $this->roleId('Planner')]);
        $this->put("/users/{$user->id}/role", ['role_id' => $this->roleId('Supervisor')]);
        $this->post("/users/{$user->id}/deactivate");
        $this->post("/users/{$user->id}/activate");

        $logs = AuditLog::where('record_type', 'users')->where('record_id', $user->id)->orderBy('id')->get();
        $this->assertSame(['approved', 'role_changed', 'deactivated', 'activated'], $logs->pluck('action')->all());
        $this->assertSame([['role' => 'Planner'], ['role' => 'Supervisor']], [$logs[1]->old_values, $logs[1]->new_values]);
        $this->assertSame([$this->administrator->id, $this->administrator->industry_template_id], [$logs[2]->user_id, $logs[2]->industry_template_id]);
        $this->get("/users/{$user->id}")->assertSee(['Role: Planner to Supervisor', 'Account status: active to inactive']);
        $this->get('/change-history')->assertForbidden();

        $this->expectException(LogicException::class);
        $logs[0]->update(['action' => 'nothing']);
    }

    public function test_the_active_and_inactive_lists(): void
    {
        $active = $this->userWithRole('Operator');
        $inactive = $this->userWithRole('Planner');
        app(UserAccountService::class)->deactivate($inactive, $this->administrator);

        $this->asAdministrator()->get('/users/active')->assertOk()->assertSee($active->email)->assertDontSee($inactive->email);
        $this->get('/users/inactive')->assertOk()->assertSee($inactive->email)->assertDontSee($active->email);
    }

    public function test_only_administrators_manage_users(): void
    {
        $target = $this->userWithRole('Operator');
        $pending = User::factory()->pending()->create();

        foreach (['Production Manager', 'Planner', 'Supervisor', 'Operator', 'Inspector', 'Quality Manager'] as $role) {
            $user = $this->userWithRole($role);
            $this->actingAs($user);
            $this->get('/users')->assertForbidden();
            $this->get("/users/{$user->id}")->assertForbidden();
            $this->put("/users/{$user->id}/role", ['role_id' => $this->roleId('Administrator')])->assertForbidden();
            $this->post("/users/{$pending->id}/approve", ['role_id' => $this->roleId('Operator')])->assertForbidden();
            $this->post("/users/{$pending->id}/reject")->assertForbidden();
            $this->post("/users/{$target->id}/deactivate")->assertForbidden();
            $this->post("/users/{$target->id}/activate")->assertForbidden();
            $this->assertSame($role, $user->fresh()->roleName());
        }
    }

    public function test_a_changed_role_applies_at_once_and_to_this_user_only(): void
    {
        $ravi = $this->userWithRole('Supervisor');
        $other = $this->userWithRole('Supervisor');

        $this->asAdministrator()->put("/users/{$ravi->id}/role", ['role_id' => $this->roleId('Production Manager')])->assertSessionHasNoErrors();

        $this->assertSame([true, false], [$ravi->fresh()->can('boms.create'), $ravi->fresh()->can('work_orders.manage_progress')]);
        $this->assertSame([false, true], [$other->fresh()->can('boms.create'), $other->fresh()->can('work_orders.issue_material')]);
        $this->put("/users/{$ravi->id}/role", ['role_id' => 999])->assertSessionHasErrors('role_id');
    }

    public function test_deactivation_ends_open_sessions_and_blocks_the_login(): void
    {
        $user = $this->userWithRole('Operator');
        $token = $user->remember_token;

        $this->asAdministrator()->post("/users/{$user->id}/deactivate")->assertSessionHasNoErrors();
        $this->assertNotSame($token, $user->refresh()->remember_token);
        $this->assertSame(0, User::permission('work_orders.record_progress')->count(), 'Cannot be assigned any more.');
        $this->get('/users?account_status=inactive')->assertSee($user->name);

        $this->actingAs($user)->getJson('/api/v1/boms')->assertForbidden();
        $this->get('/dashboard')->assertRedirect('/login')->assertSessionHas('error', 'Your account has been deactivated. Please contact your administrator.');
        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors(['email' => 'Your account has been deactivated. Please contact your administrator.']);
        $this->assertGuest();

        $this->asAdministrator()->post("/users/{$user->id}/activate")->assertSessionHasNoErrors();
        $this->assertTrue($user->refresh()->isActive());
    }

    public function test_a_rejected_employee_stays_out_and_can_be_approved_later(): void
    {
        $user = User::factory()->pending()->create();

        $this->asAdministrator()->post("/users/{$user->id}/activate")->assertSessionHasErrors('user');
        $this->put("/users/{$user->id}/role", ['role_id' => $this->roleId('Operator')])->assertSessionHasErrors('user');
        $this->post("/users/{$user->id}/reject")->assertSessionHasNoErrors();
        $this->post("/users/{$user->id}/reject")->assertSessionHasErrors('user');
        $user->refresh();
        $this->assertSame(['rejected', $this->administrator->id], [$user->approval_status->value, $user->rejected_by]);
        $this->assertNotNull($user->rejected_at);

        $this->actingAs($user)->get('/boms')->assertRedirect('/account/status');
        $this->get('/account/status')->assertSee('was not approved');

        $this->asAdministrator()->post("/users/{$user->id}/approve", ['role_id' => $this->roleId('Operator')])->assertSessionHasNoErrors();
        $this->assertTrue($user->refresh()->isActive());
    }

    public function test_an_administrator_always_remains(): void
    {
        $this->asAdministrator()->post("/users/{$this->administrator->id}/deactivate")->assertSessionHasErrors('user');
        $this->put("/users/{$this->administrator->id}/role", ['role_id' => $this->roleId('Operator')])->assertSessionHasErrors('user');
        $this->get("/users/{$this->administrator->id}")->assertOk()->assertSee('This is your own account')->assertDontSee('Save role');

        // Two administrators remove each other at the same time: the second request comes too late.
        $second = $this->userWithRole('Administrator');
        $accounts = app(UserAccountService::class);
        $accounts->deactivate($second, $this->administrator);

        try {
            $accounts->deactivate($this->administrator, $second);
            $this->fail('A deactivated administrator made a change.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertTrue($this->administrator->fresh()->isActive());
    }

    public function test_the_list_can_be_searched_and_filtered(): void
    {
        User::factory()->create(['name' => 'Raj Patel', 'employee_id' => 'EMP002', 'email' => 'raj@example.com'])->assignRole('Operator');
        User::factory()->create(['name' => 'Jigna Shah', 'employee_id' => 'EMP003', 'email' => 'jigna@example.com'])->assignRole('Production Manager');
        $this->asAdministrator();
        $list = fn (string $query): TestResponse => $this->get("/users?{$query}")->assertOk();

        foreach (['search=Raj', 'search=EMP002', 'search=raj@example', 'role_id='.$this->roleId('Operator')] as $query) {
            $list($query)->assertSee('Raj Patel')->assertDontSee('Jigna Shah');
        }

        $list('search=%25')->assertSee('No employees match');
        $list('approval_status=approved&account_status=active')->assertSee(['Raj Patel', 'Jigna Shah']);
    }

    public function test_every_permission_has_a_readable_name(): void
    {
        $this->assertEqualsCanonicalizing(Permission::pluck('name')->all(), array_keys(array_merge(...array_values(PermissionCatalog::MODULES))));
    }

    public function test_the_command_creates_an_administrator(): void
    {
        $ask = fn (string $email, string $password) => $this->artisan('user:create-admin')
            ->expectsQuestion('Full name', 'Main Admin')->expectsQuestion('Employee ID', 'adm001')->expectsQuestion('Email address', $email)->expectsQuestion('Phone number', '9876543210')
            ->expectsQuestion('Password (at least 8 characters, with letters and numbers)', $password)->expectsQuestion('Password again', $password);

        $ask('main@example.com', 'short')->assertFailed();
        $ask('main@example.com', 'secret123')->assertSuccessful();
        $this->post('/login', ['email' => 'ADM001', 'password' => 'secret123'])->assertRedirect('/dashboard');
        $this->get('/users')->assertOk();
    }

    public function test_the_role_column_follows_the_assigned_role(): void
    {
        $user = User::factory()->pending()->create();
        $this->assertNull($user->fresh()->role);

        $this->asAdministrator()->post("/users/{$user->id}/approve", ['role_id' => $this->roleId('Operator')])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'role' => 'Operator']);
        $this->put("/users/{$user->id}/role", ['role_id' => $this->roleId('Supervisor')])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'role' => 'Supervisor']);

        // The column alone gives no access.
        $user = $user->fresh();
        $user->forceFill(['role' => 'Administrator'])->save();
        $this->assertFalse($user->can('users.manage'));

        $user->removeRole('Supervisor');
        $this->assertNull($user->fresh()->role);
    }

    private function asAdministrator(): static
    {
        return $this->actingAs($this->administrator->fresh());
    }

    private function roleId(string $role): int
    {
        return Role::findByName($role)->id;
    }
}
