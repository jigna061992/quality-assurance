<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * One login per role for local demos. Never creates accounts outside local and testing.
 */
class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        foreach (array_keys(RolePermissionSeeder::ROLE_PERMISSIONS) as $role) {
            $user = User::firstOrCreate(
                ['email' => Str::slug($role, '.').'@example.test'],
                ['name' => "Demo {$role}", 'password' => 'password'],
            );

            if ($user->wasRecentlyCreated) {
                $user->assignRole($role);
            }
        }
    }
}
