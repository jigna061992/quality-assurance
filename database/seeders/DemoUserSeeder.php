<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\CurrentIndustry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * One login per shop role for local demos; user:create-admin makes the administrator. Never creates accounts outside local and testing.
 */
class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        foreach (array_keys(RolePermissionSeeder::ROLE_PERMISSIONS) as $role) {
            $user = User::firstOrNew(
                ['email' => Str::slug($role, '.').'@example.test'],
                ['name' => "Demo {$role}", 'password' => 'password'],
            );

            if (! $user->exists) {
                $user->forceFill(['industry_template_id' => app(CurrentIndustry::class)->id(), 'approval_status' => 'approved', 'account_status' => 'active'])->save();
                $user->assignRole($role);
            }
        }
    }
}
