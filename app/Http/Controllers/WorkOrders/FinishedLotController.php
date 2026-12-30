<?php

namespace App\Http\Controllers\WorkOrders;

use App\Enums\StockEntryType;
use App\Http\Controllers\Controller;
use App\Models\FinishedLot;
use App\Models\StockEntry;
use Illuminate\View\View;

class FinishedLotController extends Controller
{
    /**
     * Traceability of one lot: raw material batches and their issues, production, inspection and stock.
     */
    public function __invoke(FinishedLot $lot): View
    {
        $lot->load(['item', 'workOrder.product', 'materials.item', 'materials.batch', 'productionEntries' => ['step', 'operator', 'machine', 'finishedLot', 'reworkStep', 'reworkLot', 'reversal'], 'inspections', 'undecidedInspection', 'inspectionHistory' => ['defects.defect', 'inspector', 'reworkStep']]);

        return view('work-orders.lot', [
            'lot' => $lot,
            'materials' => $lot->materials->groupBy('material_batch_id')->filter(fn ($rows): bool => (float) $rows->sum('quantity') > 0),
            'issues' => StockEntry::with('creator')->where('work_order_id', $lot->work_order_id)
                ->whereIn('material_batch_id', $lot->materials->pluck('material_batch_id'))
                ->whereIn('type', [StockEntryType::Issued, StockEntryType::Returned])
                ->orderBy('id')->get()->groupBy('material_batch_id'),
            'stockBatch' => $lot->item->batches()->where('batch_number', $lot->stockNumber())->first(),
        ]);
    }
}
