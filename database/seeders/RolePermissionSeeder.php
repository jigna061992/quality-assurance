<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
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
        // Also runs the store: receives, accepts and issues material.
        'Production Manager' => [
            'boms.view', 'boms.create', 'boms.update_draft', 'boms.activate', 'boms.view_tree', 'boms.calculate',
            'processes.view', 'processes.manage',
            'machines.view', 'machine_groups.manage', 'machine_types.manage', 'machines.manage',
            'inspection_operations.view',
            'items.view', 'items.manage', 'stock.view', 'stock.manage', 'stock.update_quality', 'material_requests.create', 'material_requests.manage',
            'work_orders.view', 'work_orders.view_progress', 'work_orders.create', 'work_orders.release', 'work_orders.close', 'work_orders.assign', 'work_orders.issue_material',
            'planning.view', 'planning.schedule', 'planning.manage_calendar', 'quality.view',
        ],
        'Planner' => [
            'boms.view', 'boms.view_tree', 'boms.calculate', 'processes.view', 'machines.view', 'machines.manage',
            'items.view', 'stock.view',
            'work_orders.view', 'work_orders.view_progress', 'work_orders.create', 'planning.view', 'planning.schedule', 'planning.manage_calendar', 'quality.view',
        ],
        'Supervisor' => [
            'boms.view', 'boms.view_tree', 'boms.calculate', 'machines.view',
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
            'boms.view', 'boms.view_tree',
            'stock.view', 'stock.update_quality',
            'work_orders.view', 'work_orders.view_progress', 'planning.view', 'quality.view', 'quality.manage_plans', 'quality.manage_defects', 'quality.approve',
        ],
    ];

    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach (array_unique(array_merge(...array_values(self::ROLE_PERMISSIONS))) as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        // DatabaseSeeder mutes model events, which normally clear this cache.
        $registrar->forgetCachedPermissions();

        foreach (self::ROLE_PERMISSIONS as $role => $permissions) {
            Role::findOrCreate($role, 'web')->givePermissionTo($permissions);
        }

        $registrar->forgetCachedPermissions();
    }
}
