<?php

namespace App\Http\Controllers\Masters;

use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\ListItemsRequest;
use App\Http\Requests\Masters\StoreItemRequest;
use App\Models\Bom;
use App\Models\Item;
use App\Support\CurrentIndustry;
use App\Support\UnitConverter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ItemController extends Controller
{
    /**
     * All items, or only one type on the Raw Materials and Finished Products pages.
     */
    public function index(ListItemsRequest $request, ?string $onlyType = null): View
    {
        $filters = $request->validated();
        $type = $onlyType ?? $filters['type'] ?? null;

        return view('masters.items.index', [
            'items' => Item::withStockLevels()
                ->matching($filters)
                ->when($type, fn ($query, string $type) => $query->where('type', $type))
                ->when($filters['category'] ?? null, fn ($query, string $category) => $query->where('category', $category))
                ->orderBy('code')
                ->paginate(25)
                ->withQueryString(),
            'types' => ItemType::cases(),
            'categories' => $this->categories(),
            'onlyType' => $onlyType === null ? null : ItemType::from($onlyType),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Item);
    }

    public function store(StoreItemRequest $request): RedirectResponse
    {
        return $this->save(new Item(['created_by' => $request->user()->id]), $request);
    }

    public function show(int $item): View
    {
        $item = Item::withStockLevels()->findOrFail($item);

        return view('masters.items.show', [
            'item' => $item,
            'boms' => Bom::with('product')
                ->where(fn ($query) => $query->whereBelongsTo($item, 'product')->orWhereHas('items', fn ($query) => $query->whereBelongsTo($item)))
                ->latest('id')
                ->limit(20)
                ->get(),
        ]);
    }

    public function edit(Item $item): View
    {
        return $this->form($item);
    }

    public function update(StoreItemRequest $request, Item $item): RedirectResponse
    {
        return $this->save($item, $request);
    }

    public function toggleStatus(Request $request, Item $item): RedirectResponse
    {
        $item->toggleStatus($request->user());

        return back()->with('success', "{$item->label()} is now {$item->status->value}.");
    }

    private function save(Item $item, StoreItemRequest $request): RedirectResponse
    {
        $item->fill([...$request->validated(), 'updated_by' => $request->user()->id])->save();

        return redirect()->route('items.show', $item)->with('success', "{$item->label()} was saved.");
    }

    private function form(Item $item): View
    {
        return view('masters.items.form', [
            'item' => $item,
            'types' => ItemType::cases(),
            'units' => UnitConverter::units(),
            'requiresExpiry' => (bool) app(CurrentIndustry::class)->template()?->requiresExpiry(),
            'categories' => $this->categories(),
        ]);
    }

    /**
     * @return Collection<int, string>
     */
    private function categories(): Collection
    {
        return Item::whereNotNull('category')->distinct()->orderBy('category')->pluck('category');
    }
}
