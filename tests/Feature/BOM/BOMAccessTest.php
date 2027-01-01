<?php

namespace Tests\Feature\BOM;

use App\Models\Bom;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BOMAccessTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const ALL = ['boms.view', 'boms.create', 'boms.update_draft', 'boms.activate', 'boms.view_tree', 'boms.calculate'];

    /**
     * Written out from the specification rather than read from the seeder.
     *
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function roles(): array
    {
        return [
            'Production Manager' => ['Production Manager', self::ALL],
            'Planner' => ['Planner', ['boms.view', 'boms.view_tree', 'boms.calculate']],
            'Supervisor' => ['Supervisor', ['boms.view', 'boms.view_tree', 'boms.calculate']],
            'Operator' => ['Operator', []],
            'Inspector' => ['Inspector', ['boms.view', 'boms.view_tree']],
            'Quality Manager' => ['Quality Manager', ['boms.view', 'boms.view_tree']],
        ];
    }

    /**
     * @param  list<string>  $granted
     */
    #[DataProvider('roles')]
    public function test_every_bom_endpoint_enforces_the_role_matrix(string $role, array $granted): void
    {
        $user = $this->userWithRole($role);
        $bom = Bom::factory()->create();
        $endpoints = [
            ['GET', '/boms', 'boms.view'],
            ['GET', "/boms/{$bom->id}", 'boms.view'],
            ['GET', '/boms/create', 'boms.create'],
            ['POST', '/boms', 'boms.create'],
            ['POST', "/boms/{$bom->id}/versions", 'boms.create'],
            ['GET', "/boms/{$bom->id}/edit", 'boms.update_draft'],
            ['PUT', "/boms/{$bom->id}", 'boms.update_draft'],
            ['POST', "/boms/{$bom->id}/activate", 'boms.activate'],
            ['GET', "/boms/{$bom->id}/tree", 'boms.view_tree'],
            ['GET', '/boms/calculator', 'boms.calculate'],
            ['GET', '/api/v1/boms', 'boms.view'],
            ['GET', "/api/v1/boms/{$bom->id}", 'boms.view'],
            ['POST', '/api/v1/boms', 'boms.create'],
            ['POST', "/api/v1/boms/{$bom->id}/versions", 'boms.create'],
            ['PUT', "/api/v1/boms/{$bom->id}", 'boms.update_draft'],
            ['POST', "/api/v1/boms/{$bom->id}/activate", 'boms.activate'],
            ['GET', "/api/v1/boms/{$bom->id}/tree", 'boms.view_tree'],
            ['POST', "/api/v1/boms/{$bom->id}/calculate", 'boms.calculate'],
        ];

        foreach ($endpoints as [$method, $uri, $permission]) {
            $status = $this->actingAs($user)->call($method, $uri)->status();

            if (in_array($permission, $granted, true)) {
                $this->assertContains($status, [200, 201, 302, 409, 422], "{$role} should reach {$method} {$uri}");
            } else {
                $this->assertSame(403, $status, "{$role} should be refused {$method} {$uri}");
            }
        }
    }

    public function test_every_bom_route_declares_a_permission(): void
    {
        $unprotected = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_contains($route->uri(), 'boms'))
            ->reject(fn ($route): bool => in_array('auth', $route->gatherMiddleware(), true)
                && collect($route->gatherMiddleware())->contains(fn ($middleware): bool => str_starts_with($middleware, 'can:boms.') || $middleware === 'can:routing.manage'))
            ->map->uri();

        $this->assertSame([], $unprotected->values()->all());
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/boms')->assertRedirect('/login');
    }

    public function test_guest_api_request_returns_401(): void
    {
        $this->get('/api/v1/boms')->assertUnauthorized()->assertJsonStructure(['message']);
    }

    public function test_planner_sees_no_create_or_activate_controls(): void
    {
        $bom = Bom::factory()->create();

        $this->actingAs($this->userWithRole('Planner'))->get("/boms/{$bom->id}")
            ->assertOk()
            ->assertDontSee(route('boms.activate', $bom))
            ->assertDontSee(route('boms.edit', $bom))
            ->assertDontSee(route('boms.versions.store', $bom));
    }
}
