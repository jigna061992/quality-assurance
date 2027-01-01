<?php

namespace Tests\Feature\Industries;

use App\Models\IndustryTemplate;
use App\Models\User;
use App\Services\IndustrySampleService;
use App\Support\CurrentIndustry;
use Closure;
use Database\Seeders\IndustryTemplateSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

abstract class IndustryTestCase extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, IndustryTemplateSeeder::class]);
    }

    protected function industry(string $slug): IndustryTemplate
    {
        return IndustryTemplate::where('slug', $slug)->firstOrFail();
    }

    protected function loadSample(string $slug): void
    {
        $this->assertTrue(app(IndustrySampleService::class)->load($this->industry($slug)));
    }

    /**
     * A demo user of an industry whose sample is loaded.
     */
    protected function demoUser(string $slug, string $role): User
    {
        return User::where('email', IndustrySampleService::emails($this->industry($slug))[$role])->firstOrFail();
    }

    protected function asUser(string $slug, string $role): static
    {
        return $this->actingAs($this->demoUser($slug, $role));
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function in(string $slug, Closure $callback): mixed
    {
        return app(CurrentIndustry::class)->runAs($this->industry($slug), $callback);
    }
}
