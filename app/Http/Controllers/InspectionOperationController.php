<?php

namespace App\Http\Controllers;

use App\Enums\BomStatus;
use App\Models\RoutingStep;
use Illuminate\View\View;

class InspectionOperationController extends Controller
{
    /**
     * Routing steps of active BOMs that require inspection.
     */
    public function __invoke(): View
    {
        return view('inspection-operations.index', [
            'steps' => RoutingStep::with(['bom.product', 'machineGroup', 'machineType', 'machine'])
                ->where('inspection_required', true)
                ->whereHas('bom', fn ($query) => $query->where('status', BomStatus::Active))
                ->orderBy('bom_id')
                ->orderBy('step_number')
                ->paginate(25),
        ]);
    }
}
