<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Brings an existing installation in line with RolePermissionSeeder. A new installation has no
     * roles yet and gets them from that seeder.
     */
    public function up(): void
    {
        if (Role::doesntExist()) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('users.manage', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('Administrator', 'web')->givePermissionTo(Permission::where('name', '!=', 'work_orders.record_progress')->get());

        // The scope gives material issue to the Supervisor only.
        $issue = Permission::where('name', 'work_orders.issue_material')->first();

        if ($issue !== null) {
            Role::where('name', 'Production Manager')->first()?->revokePermissionTo($issue);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Role::where('name', 'Administrator')->first()?->delete();
        Permission::where('name', 'users.manage')->first()?->delete();
        $issue = Permission::where('name', 'work_orders.issue_material')->first();

        if ($issue !== null) {
            Role::where('name', 'Production Manager')->first()?->givePermissionTo($issue);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
