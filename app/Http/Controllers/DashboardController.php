<?php

namespace App\Http\Controllers;

use App\Services\DashboardStatistics;
use App\Services\UserAccountService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Open to every signed-in user. A value is null when the user may not see its module.
     */
    public function __invoke(Request $request, DashboardStatistics $statistics, UserAccountService $accounts): View
    {
        $user = $request->user();
        $canViewBoms = $user->can('boms.view');

        return view('dashboard.index', [
            'userCounts' => $user->can('users.manage') ? $accounts->counts() : null,
            'bomCounts' => $canViewBoms ? $statistics->bomCounts() : null,
            'itemCounts' => $user->can('items.view') ? $statistics->itemCounts() : null,
            'machineCounts' => $user->can('planning.view') ? $statistics->machineCounts() : null,
            'planning' => $user->can('planning.view') ? $statistics->planningToday() : null,
            'products' => $canViewBoms ? $statistics->productsWithCurrentBom() : null,
            'workOrders' => $user->can('work_orders.view') ? $statistics->workOrderCounts() : null,
            'activeOrders' => $user->can('work_orders.view_progress') ? $statistics->activeOrders($user) : null,
            'quality' => $user->can('quality.view') ? $statistics->inspectionTotals() : null,
            'activities' => $canViewBoms ? $statistics->recentActivities() : null,
        ]);
    }
}
