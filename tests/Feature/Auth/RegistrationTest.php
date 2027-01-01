<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const RAVI = ['name' => 'Ravi', 'employee_id' => 'emp001', 'email' => 'Ravi@Example.com', 'phone' => '9876543210', 'industry_template_id' => 1, 'password' => 'secret123', 'password_confirmation' => 'secret123'];

    public function test_registration_makes_a_pending_account_without_a_role(): void
    {
        $this->get('/register')->assertOk()->assertSee('Employee ID');
        $this->post('/register', self::RAVI)->assertRedirect('/login')->assertSessionHas('success', 'Registration successful! Your account is awaiting administrator approval.');

        $user = User::sole();
        $this->assertGuest();
        $this->assertSame(['EMP001', 'ravi@example.com', 'pending', 'pending'], [$user->employee_id, $user->email, $user->approval_status->value, $user->account_status->value]);
        $this->assertTrue(Hash::check('secret123', $user->password));
        $this->assertCount(0, $user->roles);
    }

    public function test_a_role_or_status_in_the_request_is_ignored(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->post('/register', [...self::RAVI, 'role' => 'Administrator', 'role_id' => 7, 'roles' => ['Administrator'], 'permissions' => ['users.manage'], 'approval_status' => 'approved', 'account_status' => 'active', 'approved_by' => 1])->assertRedirect('/login');

        $user = User::sole();
        $this->assertCount(0, $user->roles);
        $this->assertCount(0, $user->permissions);
        $this->assertFalse($user->isActive());
        $this->assertNull($user->approved_by);
    }

    public function test_duplicates_and_invalid_input_are_refused(): void
    {
        User::factory()->create(['employee_id' => 'EMP001', 'email' => 'ravi@example.com']);

        $this->post('/register', self::RAVI)->assertSessionHasErrors(['employee_id', 'email']);
        $this->post('/register', ['password' => 'short', 'password_confirmation' => 'other', 'phone' => 'abc', 'employee_id' => 'a@b'])->assertSessionHasErrors(['name', 'employee_id', 'email', 'phone', 'password']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_is_throttled(): void
    {
        foreach (range(1, 10) as $attempt) {
            $this->post('/register')->assertSessionHasErrors('email');
        }

        $this->post('/register', self::RAVI)->assertTooManyRequests();
    }

    public function test_employees_sign_in_with_their_employee_id(): void
    {
        $user = User::factory()->create(['employee_id' => 'EMP001']);

        $this->post('/login', ['email' => 'emp001', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => ' emp001 ', 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_pending_user_only_sees_the_waiting_page(): void
    {
        $this->seed(RolePermissionSeeder::class);
        // Even a role does not help before the approval.
        $user = User::factory()->pending()->create()->assignRole('Production Manager');

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');

        foreach (['/dashboard', '/profile', '/boms', '/work-orders', '/users'] as $page) {
            $this->get($page)->assertRedirect('/account/status');
        }

        $this->get('/account/status')->assertOk()->assertSee('is awaiting administrator approval')->assertSee('Logout');
        $this->getJson('/api/v1/boms')->assertForbidden();
        $this->post('/boms')->assertRedirect('/account/status');
        $this->assertFalse($user->can('boms.view'));
        $this->post('/logout')->assertRedirect('/login');
    }

    public function test_a_guest_gets_401_from_the_api_and_the_login_page_elsewhere(): void
    {
        $this->getJson('/api/v1/boms')->assertUnauthorized();
        $this->get('/users')->assertRedirect('/login');
        $this->get('/account/status')->assertRedirect('/login');
    }

    public function test_a_forgotten_password_can_be_reset_with_the_link(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->get('/forgot-password')->assertOk();
        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHas('success');
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('success');
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $this->get("/reset-password/{$notification->token}?email={$user->email}")->assertOk();
            $input = ['email' => $user->email, 'password' => 'changed123', 'password_confirmation' => 'changed123'];
            $this->post('/reset-password', [...$input, 'token' => 'wrong'])->assertSessionHasErrors('email');
            $this->post('/reset-password', [...$input, 'token' => $notification->token])->assertRedirect('/login');

            return true;
        });
        $this->assertTrue(Hash::check('changed123', $user->refresh()->password));
    }
}
