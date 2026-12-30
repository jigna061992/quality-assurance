<?php

namespace Tests;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Database tests rebuild their schema, so refuse to start against the real database
     * (for example when a cached configuration hides the settings in phpunit.xml).
     */
    public function createApplication()
    {
        $app = parent::createApplication();
        $connection = $app['config']['database.default'];

        if ($app['config']["database.connections.{$connection}.database"] === 'production_quality_system') {
            throw new RuntimeException('Tests must not run against the production_quality_system database. Run "php artisan config:clear" first.');
        }

        return $app;
    }

    protected function userWithRole(string $role): User
    {
        $this->seed(RolePermissionSeeder::class);

        return User::factory()->create()->assignRole($role);
    }
}
