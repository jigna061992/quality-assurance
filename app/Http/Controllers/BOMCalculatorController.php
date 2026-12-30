<?php

namespace App\Http\Controllers;

use App\Enums\BomStatus;
use App\Http\Requests\MaterialCalculatorRequest;
use App\Models\Bom;
use App\Services\BOMCalculationService;
use App\Services\BOMTimeCalculationService;
use Illuminate\View\View;

class BOMCalculatorController extends Controller
{
    public function __invoke(
        MaterialCalculatorRequest $request,
        BOMCalculationService $materials,
        BOMTimeCalculationService $times,
    ): View {
        $activeBoms = Bom::with('product')
            ->where('status', BomStatus::Active)
            ->get()
            ->sortBy('product.code');
        $selectedBom = $activeBoms->firstWhere('id', (int) old('bom_id', $request->query('bom_id')));

        $quantity = $request->isCalculating() && $selectedBom ? $request->plannedQuantity() : null;

        return view('boms.calculator', [
            'activeBoms' => $activeBoms,
            'selectedBom' => $selectedBom,
            'result' => $quantity === null ? null : $materials->calculate($selectedBom, $quantity),
            'productionTime' => $quantity === null ? null : $times->calculate($selectedBom, $quantity),
        ]);
    }
}
