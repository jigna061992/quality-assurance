<?php

namespace App\Http\Controllers\Stock;

use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StoreOutwardRequest;
use App\Models\Item;
use App\Models\WorkOrder;
use App\Services\WorkOrders\MaterialBalances;
use App\Services\WorkOrders\WorkOrderMaterialService;
use App\Support\Decimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The store's side of the material issue: the same rules and the same ledger as the Material Issue
 * page of the work order, with the batches chosen automatically.
 */
class OutwardController extends Controller
{
    public function create(Request $request, MaterialBalances $balances): View
    {
        $orders = WorkOrder::with('product')->whereIn('status', WorkOrderStatus::OPEN_FOR_PRODUCTION)->orderBy('due_date')->orderBy('id')->get();
        $order = $orders->firstWhere('id', $request->integer('work_order_id'));
        $open = $order === null ? collect() : $balances->of($order)->filter(fn (array $balance): bool => bccomp($balance['remaining'], '0', 6) > 0);
        $items = Item::withStockLevels()->active()->findMany($open->keys())->keyBy('id');

        return view('stock.outward', [
            'orders' => $orders,
            'order' => $order,
            'materials' => $open->only($items->keys())->map(fn (array $balance, int $itemId): array => ['item' => $items[$itemId], 'remaining' => $balance['remaining']]),
            'inactiveMaterials' => $open->except($items->keys())->map(fn (array $balance): string => $balance['item']->label()),
        ]);
    }

    public function store(StoreOutwardRequest $request, WorkOrderMaterialService $materials): RedirectResponse
    {
        $order = WorkOrder::findOrFail($request->validated('work_order_id'));
        $item = Item::findOrFail($request->validated('item_id'));
        $materials->issueFirstExpiryFirst($order, $item, $request->validated('issued_quantity'), $request->movement(), $request->user());

        return redirect()->route('stock.outward', ['work_order_id' => $order->id])
            ->with('success', Decimal::trim($request->validated('issued_quantity'))." {$item->unit} of {$item->label()} was issued to {$order->number()}.");
    }
}
