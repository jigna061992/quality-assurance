<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * The sidebar menu. It only lists pages the user may open; the routes themselves enforce
 * the permissions. Pages that are not built yet come from PlannedPages.
 *
 * @phpstan-type MenuItem array{label: string, route: string, active: list<string>, permission: ?string, isPlanned: bool, group: ?string}
 * @phpstan-type MenuSection array{label: string, icon: string, items: list<MenuItem>, isGroup: bool}
 */
class Navigation
{
    public function __construct(private Terminology $terms) {}

    /**
     * Sections with at least one item the user may open.
     *
     * @return list<MenuSection>
     */
    public function sectionsFor(User $user): array
    {
        // Administrators only see the dashboard and their users; the profile is in the account menu.
        $isAdministrator = $user->can('users.manage');

        return collect($this->menu())
            ->map(fn (array $section): array => [
                ...$section,
                'items' => array_values(array_filter(
                    $section['items'],
                    fn (array $item): bool => $item['permission'] === null ? ! $isAdministrator || $item['route'] === 'dashboard' : $user->can($item['permission']),
                )),
            ])
            ->filter(fn (array $section): bool => $section['items'] !== [])
            ->values()
            ->all();
    }

    /**
     * The menu entry the current page belongs to.
     *
     * @param  list<MenuSection>  $sections
     * @return array{section: MenuSection, item: MenuItem}|null
     */
    public function current(array $sections): ?array
    {
        foreach ($sections as $section) {
            foreach ($section['items'] as $item) {
                if (Route::is(...$item['active'])) {
                    return ['section' => $section, 'item' => $item];
                }
            }
        }

        return null;
    }

    /**
     * @return list<MenuSection>
     */
    private function menu(): array
    {
        return [
            $this->section('Dashboard', 'layout-dashboard', [
                $this->item('Manufacturing Overview', 'dashboard'),
            ], isGroup: false),
            $this->section('Master Items', 'boxes', [
                ...$this->group('Items', [
                    $this->item('All Items', 'items.index', 'items.view', ['items.index', 'items.show', 'items.edit']),
                    $this->item('Add Item', 'items.create', 'items.manage'),
                    $this->item('Raw Materials', 'items.raw-materials', 'items.view'),
                    $this->item('Finished Products', 'items.finished-products', 'items.view'),
                    $this->planned('units.index'),
                ]),
                ...$this->group('Machines', [
                    $this->item('Machine List', 'machines.index', 'machines.view', ['machines.*']),
                    $this->item('Machine Groups', 'machine-groups.index', 'machines.view', ['machine-groups.*']),
                    $this->item('Machine Types', 'machine-types.index', 'machines.view', ['machine-types.*']),
                ]),
                $this->item('Processes', 'processes.index', 'processes.view', ['processes.*']),
                $this->item('Change History', 'change-history', 'audit.view'),
            ]),
            $this->section('Material Stock', 'package', [
                $this->item('Stock Overview', 'stock.index', 'stock.view', ['stock.index', 'stock.show', 'stock.issue']),
                $this->item('Stock Inward', 'stock.receive', 'stock.manage'),
                $this->item('Stock Outward', 'stock.outward', 'stock.manage'),
                $this->item('Material Batches', 'stock.batches', 'stock.view', ['stock.batches', 'stock.batches.*']),
                $this->item('Stock Transactions', 'stock.entries', 'stock.view'),
                $this->item('Material Requests', 'material-requests.index', 'stock.view', ['material-requests.*']),
            ]),
            $this->section('BOM Management', 'network', [
                $this->item('BOM List', 'boms.index', 'boms.view', ['boms.index', 'boms.show', 'boms.edit', 'boms.tree']),
                $this->item('Create BOM', 'boms.create', 'boms.create'),
                $this->item('Material Calculator', 'boms.calculator', 'boms.calculate'),
                $this->item('BOM Routing', 'bom-routing.index', 'boms.view', ['bom-routing.index', 'boms.routing.*']),
            ]),
            $this->section('Work Orders', 'clipboard-list', [
                $this->item('All Work Orders', 'work-orders.index', 'work_orders.view', ['work-orders.index', 'work-orders.show', 'work-orders.edit', 'work-orders.lots.show']),
                $this->item('Create Work Order', 'work-orders.create', 'work_orders.create'),
                $this->item('Material Issue', 'work-orders.material-issue', 'work_orders.view', ['work-orders.material-issue', 'work-orders.materials']),
                $this->item('Production Progress', 'work-orders.progress', 'work_orders.view_progress', ['work-orders.progress', 'work-orders.progress.*']),
                $this->item('Work Order History', 'work-orders.history', 'work_orders.view'),
            ]),
            $this->section('Production Planning', 'calendar-days', [
                // Shares the page of Master Items > Machines > Machine List, which is the entry that gets highlighted.
                $this->item('Machine Master', 'machines.index', 'machines.view', []),
                $this->item('Production Calendar', 'planning.calendar', 'planning.view', ['planning.calendar', 'planning.shifts.*']),
                $this->item('Schedule Board', 'planning.schedule', 'planning.view'),
                $this->item('Load View', 'planning.load', 'planning.view'),
                $this->item('Late List', 'planning.late-orders', 'planning.view'),
            ]),
            $this->section('Quality Control', 'shield-check', [
                $this->item('Inspection Plans', 'quality.inspection-plans.index', 'quality.view', ['quality.inspection-plans.*']),
                $this->item('Pending Inspections', 'quality.pending', 'quality.view', ['quality.pending', 'quality.inspect']),
                $this->item('Inspection Results', 'quality.results', 'quality.view', ['quality.results', 'quality.inspections.*']),
                $this->item('Defect Master', 'quality.defects.index', 'quality.view', ['quality.defects.*']),
                $this->item('Rejection Report', 'quality.rejection-reports', 'quality.view'),
                $this->item('Inspection Operations', 'inspection-operations.index', 'inspection_operations.view'),
            ]),
            $this->section('Reports', 'chart-column', [
                $this->planned('reports.production'),
                $this->planned('reports.material'),
                $this->planned('reports.quality'),
                // Shares the page of Quality Control > Rejection Report.
                $this->item('Rejection Report', 'quality.rejection-reports', 'quality.view', []),
            ]),
            $this->section('User Management', 'users', [
                $this->item('All Users', 'users.index', 'users.manage', ['users.index', 'users.show']),
                $this->item('Active Users', 'users.active', 'users.manage'),
                $this->item('Inactive Users', 'users.inactive', 'users.manage'),
            ]),
            $this->section('Settings', 'settings', [
                $this->item('My Profile', 'profile'),
            ]),
        ];
    }

    /**
     * @param  list<MenuItem>  $items
     * @param  bool  $isGroup  False for a section that is itself a link to its only page.
     * @return MenuSection
     */
    private function section(string $label, string $icon, array $items, bool $isGroup = true): array
    {
        return ['label' => $this->terms->translate($label), 'icon' => $icon, 'items' => $items, 'isGroup' => $isGroup];
    }

    /**
     * Items that share a submenu of their section. They stay part of the flat item list.
     *
     * @param  list<MenuItem>  $items
     * @return list<MenuItem>
     */
    private function group(string $label, array $items): array
    {
        return array_map(fn (array $item): array => [...$item, 'group' => $this->terms->translate($label)], $items);
    }

    /**
     * @param  list<string>|null  $active  Route name patterns that highlight the item.
     * @return MenuItem
     */
    private function item(string $label, string $route, ?string $permission = null, ?array $active = null): array
    {
        return ['label' => $this->terms->translate($label), 'route' => $route, 'active' => $active ?? [$route], 'permission' => $permission, 'isPlanned' => PlannedPages::has($route), 'group' => null];
    }

    /**
     * @param  list<string>|null  $active
     * @return MenuItem
     */
    private function planned(string $route, ?array $active = null): array
    {
        $page = PlannedPages::PAGES[$route];

        return $this->item($page['title'], $route, $page['permission'], $active);
    }
}
