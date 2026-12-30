<?php

namespace App\Http\Controllers\Quality;

use App\Http\Controllers\Controller;
use App\Http\Requests\Quality\RejectionReportRequest;
use App\Models\Defect;
use App\Models\Inspection;
use App\Models\Item;
use App\Models\Machine;
use App\Models\Process;
use App\Models\WorkOrder;
use App\Services\RejectionReportService;
use Illuminate\View\View;

class RejectionReportController extends Controller
{
    public function __invoke(RejectionReportRequest $request, RejectionReportService $report): View
    {
        $filters = $request->validated();
        $orders = WorkOrder::with('product')->whereIn('id', Inspection::completed()->select('work_order_id'))->latest('id')->get();

        return view('quality.rejection-report', [
            'totals' => $report->totals($filters),
            'byDefect' => $report->byDefect($filters),
            'inspections' => $report->details($filters),
            'isFiltered' => array_filter($filters) !== [],
            'products' => Item::products()->orderBy('code')->get(),
            'orders' => $orders,
            'processes' => Process::orderBy('name')->get(),
            'machines' => Machine::orderBy('code')->get(),
            'defects' => Defect::orderBy('code')->get(),
        ]);
    }
}
