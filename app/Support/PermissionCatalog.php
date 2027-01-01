<?php

namespace App\Support;

use Spatie\Permission\Models\Role;

/**
 * Readable names of the permissions, by module, to show what a role can do.
 */
class PermissionCatalog
{
    /** @var array<string, array<string, string>> */
    public const MODULES = [
        'Items' => ['items.view' => 'View', 'items.manage' => 'Create and edit'],
        'BOM and routing' => [
            'boms.view' => 'View', 'boms.view_tree' => 'BOM tree', 'boms.calculate' => 'Material calculator',
            'boms.create' => 'Create', 'boms.update_draft' => 'Edit drafts', 'boms.activate' => 'Activate', 'routing.manage' => 'Create and edit routing',
        ],
        'Work orders' => [
            'work_orders.view' => 'View all', 'work_orders.view_progress' => 'View production progress', 'work_orders.create' => 'Create and edit drafts',
            'work_orders.release' => 'Release, hold and cancel', 'work_orders.close' => 'Complete and close', 'work_orders.assign' => 'Assign operators',
            'work_orders.issue_material' => 'Issue material', 'work_orders.manage_progress' => 'Record and reverse progress', 'work_orders.record_progress' => 'Record own work',
        ],
        'Production planning' => ['planning.view' => 'View', 'planning.schedule' => 'Schedule', 'planning.manage_calendar' => 'Edit calendar'],
        'Quality control' => [
            'quality.view' => 'View', 'quality.inspect' => 'Enter results', 'quality.manage_plans' => 'Create plans', 'quality.manage_defects' => 'Manage defects',
            'quality.approve' => 'Special approval', 'inspection_operations.view' => 'Inspection operations',
        ],
        'Material stock' => [
            'stock.view' => 'View', 'stock.manage' => 'Receive, issue and adjust', 'stock.update_quality' => 'Change batch quality status',
            'material_requests.create' => 'Create material requests', 'material_requests.manage' => 'Manage material requests',
        ],
        'Processes and machines' => [
            'processes.view' => 'View processes', 'processes.manage' => 'Edit processes', 'machines.view' => 'View machines',
            'machine_groups.manage' => 'Edit machine groups', 'machine_types.manage' => 'Edit machine types', 'machines.manage' => 'Edit machines',
        ],
        'Users' => ['users.manage' => 'Activate users and assign roles'],
        'Change history and demo' => ['audit.view' => 'View change history', 'demo.reset' => 'Reset the demo data'],
    ];

    /**
     * @return array<string, list<string>> Module => what the role can do there; empty for no access.
     */
    public static function accessOf(Role $role): array
    {
        $granted = $role->permissions->pluck('name')->flip()->all();

        return array_map(fn (array $permissions): array => array_values(array_intersect_key($permissions, $granted)), self::MODULES);
    }
}
