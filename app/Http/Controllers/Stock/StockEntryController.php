<?php

namespace App\Http\Controllers\Stock;

use App\Enums\StockEntryType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\ListStockRequest;
use App\Models\StockEntry;
use Illuminate\View\View;

class StockEntryController extends Controller
{
    public function __invoke(ListStockRequest $request): View
    {
        $filters = $request->validated();

        return view('stock.entries', [
            'entries' => StockEntry::with(['item', 'batch', 'creator'])
                ->when($filters['search'] ?? null, fn ($query, string $term) => $query->where(fn ($query) => $query
                    ->whereLike('reference', "%{$term}%")
                    ->orWhereHas('batch', fn ($query) => $query->whereLike('batch_number', "%{$term}%"))
                    ->orWhereHas('item', fn ($query) => $query->matching(['search' => $term]))))
                ->when($filters['entry_type'] ?? null, fn ($query, string $type) => $query->where('type', $type))
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'types' => StockEntryType::cases(),
        ]);
    }
}
