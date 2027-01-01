<?php

namespace App\Http\Controllers\Stock;

use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\ListStockRequest;
use App\Models\Item;
use App\Models\StockEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StockController extends Controller
{
    public function index(ListStockRequest $request): View
    {
        $filters = $request->validated();
        $materials = fn (): Builder => Item::withStockLevels()->where('type', ItemType::Material);

        return view('stock.index', [
            'items' => $materials()
                ->matching(['search' => $filters['search'] ?? null])
                ->when($filters['low'] ?? false, fn ($query) => $query->lowOnStock())
                ->when($filters['level'] ?? null, fn ($query, string $level) => $level === 'low' ? $query->belowMinimum() : $query->outOfStock())
                ->orderBy('code')
                ->paginate(25)
                ->withQueryString(),
            'counts' => [
                'total' => $materials()->count(),
                'low' => $materials()->belowMinimum()->count(),
                'out' => $materials()->outOfStock()->count(),
            ],
            // Kilograms and pieces cannot be added up, so every unit has its own totals.
            'totals' => DB::query()->fromSub($materials()->toBase(), 'levels')->select('unit')
                ->selectRaw('sum(stock_usable) as available, sum(stock_received) as inward, sum(stock_issued) as outward')
                ->groupBy('unit')->orderBy('unit')->get(),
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
