<?php

namespace App\Http\Controllers\Stock;

use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\ListStockRequest;
use App\Models\Item;
use App\Models\StockEntry;
use Illuminate\View\View;

class StockController extends Controller
{
    public function index(ListStockRequest $request): View
    {
        $filters = $request->validated();

        return view('stock.index', [
            'items' => Item::withStockLevels()
                ->where('type', ItemType::Material)
                ->matching(['search' => $filters['search'] ?? null])
                ->when($filters['low'] ?? false, fn ($query) => $query->lowOnStock())
                ->orderBy('code')
                ->paginate(25)
                ->withQueryString(),
        ]);
    }

    public function show(int $item): View
    {
        $item = Item::withStockLevels()->where('type', ItemType::Material)->findOrFail($item);

        return view('stock.show', [
            'item' => $item,
            'batches' => $item->batches()->firstExpiryFirst()->paginate(15, pageName: 'batches'),
            'entries' => StockEntry::with(['batch', 'creator'])->whereBelongsTo($item)->latest('id')->limit(10)->get(),
        ]);
    }
}
