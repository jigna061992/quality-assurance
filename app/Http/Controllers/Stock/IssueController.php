<?php

namespace App\Http\Controllers\Stock;

use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StoreIssueRequest;
use App\Models\Item;
use App\Models\StockEntry;
use App\Services\MaterialStockService;
use App\Support\Decimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class IssueController extends Controller
{
    public function create(int $item): View
    {
        $item = Item::withStockLevels()->where('type', ItemType::Material)->findOrFail($item);

        return view('stock.issue', [
            'item' => $item,
            'batches' => $item->batches()->usable()->firstExpiryFirst()->get(),
        ]);
    }

    public function store(StoreIssueRequest $request, Item $item, MaterialStockService $stock): RedirectResponse
    {
        $batchId = $request->validated('batch_id');
        $entries = $stock->issue($item, $request->validated('quantity'), $batchId === null ? null : (int) $batchId, $request->movement(), $request->user());
        $issued = $entries->load('batch')
            ->map(fn (StockEntry $entry): string => Decimal::trim(ltrim($entry->quantity, '-'))." {$item->unit} from {$entry->batch->batch_number}")
            ->join(', ', ' and ');

        return redirect()->route('stock.show', $item)->with('success', "Issued {$issued}.");
    }
}
