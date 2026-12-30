<?php

namespace App\Http\Controllers\Stock;

use App\Enums\BatchStatus;
use App\Enums\ItemType;
use App\Enums\MaterialRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StoreReceiptRequest;
use App\Models\Item;
use App\Models\MaterialRequest;
use App\Services\MaterialStockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReceiptController extends Controller
{
    public function create(Request $request): View
    {
        $requests = MaterialRequest::with('item')->whereIn('status', MaterialRequestStatus::OPEN_FOR_RECEIPT)->orderBy('id')->get();
        $selectedRequest = $requests->firstWhere('id', $request->integer('material_request_id'));

        return view('stock.receive', [
            'materials' => Item::active()->where('type', ItemType::Material)->orderBy('code')->get(),
            'materialRequests' => $requests,
            'selectedRequest' => $selectedRequest,
            'selectedItemId' => $selectedRequest?->item_id ?? $request->integer('item_id'),
            'statuses' => BatchStatus::forReceiptBy($request->user()),
        ]);
    }

    public function store(StoreReceiptRequest $request, MaterialStockService $stock): RedirectResponse
    {
        $batch = $stock->receive(Item::findOrFail($request->validated('item_id')), $request->validated(), $request->user());

        return redirect()->route('stock.batches.show', $batch)->with('success', "Batch {$batch->batch_number} was received as {$batch->quality_status->label()}.");
    }
}
