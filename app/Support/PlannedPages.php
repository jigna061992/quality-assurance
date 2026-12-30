<?php

namespace App\Support;

/**
 * Pages of modules that are in the project scope but not built yet. Each one shows a
 * "Coming soon" page and is already protected by the permission of its module.
 *
 * When a module is built, remove its entry here and define the real route with the same name.
 */
final class PlannedPages
{
    /** @var array<string, array{uri: string, permission: string, title: string, description: string}> Keyed by route name. */
    public const PAGES = [
        'reports.production' => ['uri' => 'reports/production', 'permission' => 'work_orders.view', 'title' => 'Production Report', 'description' => 'Planned and completed quantities by work order and period.'],
        'reports.material' => ['uri' => 'reports/material-consumption', 'permission' => 'work_orders.view', 'title' => 'Material Consumption Report', 'description' => 'Required, issued and consumed material.'],
        'reports.quality' => ['uri' => 'reports/quality', 'permission' => 'quality.view', 'title' => 'Quality Report', 'description' => 'Inspection outcomes by product and period.'],

        'units.index' => ['uri' => 'units', 'permission' => 'items.view', 'title' => 'Units', 'description' => 'Units of measure and their conversions.'],
    ];

    public static function has(string $routeName): bool
    {
        return array_key_exists($routeName, self::PAGES);
    }
}
