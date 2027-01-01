<?php

namespace Database\Seeders;

use App\Models\IndustryTemplate;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Safe to run in any environment and more than once: it only adds what is missing.
 */
class RolePermissionSeeder extends Seeder
{
    /** @var array<string, list<string>> */
    public const ROLE_PERMISSIONS = [
        // Owns the master data and runs the store. The Supervisor can also issue material to work orders.
        'Production Manager' => [
            'boms.view', 'boms.create', 'boms.update_draft', 'boms.activate', 'boms.view_tree', 'boms.calculate', 'routing.manage',
            'processes.view', 'processes.manage',
            'machines.view', 'machine_groups.manage', 'machine_types.manage', 'machines.manage',
            'inspection_operations.view',
            'items.view', 'items.manage', 'stock.view', 'stock.manage', 'stock.update_quality', 'material_requests.create', 'material_requests.manage',
            'work_orders.view', 'work_orders.view_progress', 'work_orders.create', 'work_orders.release', 'work_orders.close', 'work_orders.assign', 'work_orders.issue_material',
            'planning.view', 'planning.schedule', 'planning.manage_calendar', 'quality.view', 'audit.view', 'demo.reset',
        ],
        // Views master data and uses it for the routing of draft BOMs.
        'Planner' => [
            'boms.view', 'boms.view_tree', 'boms.calculate', 'routing.manage', 'processes.view', 'machines.view',
            'items.view', 'stock.view',
            'work_orders.view', 'work_orders.view_progress', 'work_orders.create', 'planning.view', 'planning.schedule', 'planning.manage_calendar', 'quality.view',
        ],
        'Supervisor' => [
            'boms.view', 'boms.view_tree', 'boms.calculate', 'processes.view', 'machines.view',
            'items.view', 'stock.view',
            'work_orders.view', 'work_orders.view_progress', 'work_orders.issue_material', 'work_orders.manage_progress', 'work_orders.assign',
            'planning.view', 'quality.view',
        ],
        // Operators only see and record the steps assigned to them.
        'Operator' => ['work_orders.view_progress', 'work_orders.record_progress'],
        'Inspector' => [
            'boms.view', 'boms.view_tree', 'inspection_operations.view',
            'stock.view', 'stock.update_quality',
            'work_orders.view', 'work_orders.view_progress', 'quality.view', 'quality.inspect',
        ],
        'Quality Manager' => [
            'boms.view', 'boms.view_tree', 'processes.view', 'machines.view',
            'items.view', 'stock.view', 'stock.update_quality',
            'work_orders.view', 'work_orders.view_progress', 'planning.view', 'quality.view', 'quality.manage_plans', 'quality.manage_defects', 'quality.approve',
        ],
    ];

    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach (array_unique(array_merge(['users.manage'], ...array_values(self::ROLE_PERMISSIONS))) as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $permissionIds = Permission::pluck('id', 'name');
        $permissions = [
            ...self::ROLE_PERMISSIONS,
            // Manages the users of the industry and nothing else.
            User::ADMINISTRATOR => ['users.manage'],
        ];

        // Every industry has its own set of roles, so that they can differ later.
        foreach (IndustryTemplate::orderBy('id')->pluck('id') as $industryId) {
            DB::table('roles')->insertOrIgnore(array_map(
                fn (string $name): array => ['industry_template_id' => $industryId, 'name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()],
                array_keys($permissions),
            ));

            $roleIds = Role::where('industry_template_id', $industryId)->pluck('id', 'name');

            DB::table('role_has_permissions')->insertOrIgnore(collect($permissions)->flatMap(
                fn (array $names, string $role): array => array_map(fn (string $name): array => ['role_id' => $roleIds[$role], 'permission_id' => $permissionIds[$name]], $names),
            )->values()->all());
        }

        $registrar->forgetCachedPermissions();
    }
}
