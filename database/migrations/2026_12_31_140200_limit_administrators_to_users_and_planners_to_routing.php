<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Brings the roles of every industry in line with RolePermissionSeeder. A new installation has no
 * roles yet and gets them from that seeder.
 */
return new class extends Migration
{
    private const GRANTED = [
        'Production Manager' => ['routing.manage', 'work_orders.issue_material', 'audit.view', 'demo.reset'],
        'Planner' => ['routing.manage'],
        'Supervisor' => ['processes.view'],
        'Quality Manager' => ['items.view', 'processes.view', 'machines.view'],
    ];

    public function up(): void
    {
        if (DB::table('roles')->doesntExist()) {
            return;
        }

        $this->forgetCache();

        foreach (array_unique(array_merge(...array_values(self::GRANTED))) as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (self::GRANTED as $role => $permissions) {
            $this->grant($role, $permissions);
        }

        // Administrators only manage users, and planners only view master data.
        DB::table('role_has_permissions')->whereIn('role_id', $this->roleIds('Administrator'))->whereNotIn('permission_id', $this->permissionIds(['users.manage']))->delete();
        DB::table('role_has_permissions')->whereIn('role_id', $this->roleIds('Planner'))->whereIn('permission_id', $this->permissionIds(['machines.manage']))->delete();
        $this->forgetCache();
    }

    public function down(): void
    {
        foreach (self::GRANTED as $role => $permissions) {
            DB::table('role_has_permissions')->whereIn('role_id', $this->roleIds($role))->whereIn('permission_id', $this->permissionIds($permissions))->delete();
        }

        DB::table('permissions')->whereIn('name', ['routing.manage', 'audit.view'])->delete();
        $this->grant('Planner', ['machines.manage']);
        $this->grant('Administrator', DB::table('permissions')->where('name', '!=', 'work_orders.record_progress')->pluck('name')->all());
        $this->forgetCache();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function grant(string $role, array $permissions): void
    {
        foreach ($this->roleIds($role) as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(array_map(fn (int $id): array => ['role_id' => $roleId, 'permission_id' => $id], $this->permissionIds($permissions)));
        }
    }

    /**
     * @return list<int>
     */
    private function roleIds(string $name): array
    {
        return DB::table('roles')->where('name', $name)->pluck('id')->all();
    }

    /**
     * @param  list<string>  $names
     * @return list<int>
     */
    private function permissionIds(array $names): array
    {
        return DB::table('permissions')->whereIn('name', $names)->pluck('id')->all();
    }

    private function forgetCache(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
