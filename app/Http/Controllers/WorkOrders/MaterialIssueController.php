<?php

namespace App\Http\Controllers\WorkOrders;

use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\WorkOrders\IssueMaterialRequest;
use App\Http\Requests\WorkOrders\ListWorkOrdersRequest;
use App\Http\Requests\WorkOrders\ReturnMaterialRequest;
use App\Models\Item;
use App\Models\MaterialBatch;
use App\Models\WorkOrder;
use App\Services\WorkOrders\MaterialBalances;
use App\Services\WorkOrders\WorkOrderMaterialService;
use App\Support\Decimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MaterialIssueController extends Controller
{
    public function __construct(private WorkOrderMaterialService $materials, private MaterialBalances $balances) {}

    /**
     * Orders that can still receive or return material.
     */
    public function index(ListWorkOrdersRequest $request): View
    {
        $orders = WorkOrder::with(['product', 'materials.item'])
            ->whereIn('status', WorkOrderStatus::OPEN_FOR_RETURNS)
            ->when($request->validated('search'), fn ($query, string $term) => $query->search($term))
            ->orderBy('due_date')
            ->paginate(10)
            ->withQueryString();

        return view('work-orders.material-issue', [
            'orders' => $orders,
            'balances' => $orders->getCollection()->mapWithKeys(fn (WorkOrder $order): array => [$order->id => $this->balances->of($order)]),
        ]);
    }

    public function show(WorkOrder $workOrder): View
    {
        $workOrder->load('product');
        $balances = $this->balances->of($workOrder);
        $items = Item::withStockLevels()->with(['batches' => fn ($query) => $query->usable()->firstExpiryFirst()])->findMany($balances->keys())->keyBy('id');

        return view('work-orders.materials', [
            'order' => $workOrder,
            'rows' => $balances->map(fn (array $balance, int $itemId): array => [
                ...$balance,
                'item' => $items[$itemId],
                'suggested' => $this->suggestedQuantities($items[$itemId]->batches, $balance['remaining']),
            ]),
            'canIssue' => $workOrder->isOpenForProduction(),
            'canReturn' => in_array($workOrder->status, WorkOrderStatus::OPEN_FOR_RETURNS, true),
        ]);
    }

    public function issue(IssueMaterialRequest $request, WorkOrder $workOrder, Item $item): RedirectResponse
    {
        return $this->perform($workOrder, "issue-{$item->id}", function () use ($request, $workOrder, $item): string {
            $this->materials->issue($workOrder, $item, $request->validated('quantities'), $request->movement(), $request->user());

            return "{$item->label()} was issued to {$workOrder->number()}.";
        });
    }

    public function returnMaterial(ReturnMaterialRequest $request, WorkOrder $workOrder, MaterialBatch $batch): RedirectResponse
    {
        return $this->perform($workOrder, "return-{$batch->id}", function () use ($request, $workOrder, $batch): string {
            $this->materials->returnUnused($workOrder, $batch, $request->validated('quantity'), $request->movement(), $request->user());

            return "The return to batch {$batch->batch_number} was recorded.";
        });
    }

    /**
     * First expiry, first out.
     *
     * @param  Collection<int, MaterialBatch>  $batches
     * @return array<int, string> Batch id => quantity.
     */
    private function suggestedQuantities(Collection $batches, string $remaining): array
    {
        $suggested = [];

        foreach ($batches as $batch) {
            $quantity = bccomp($remaining, $batch->available_quantity, 6) > 0 ? $batch->available_quantity : $remaining;
            $suggested[$batch->id] = bccomp($quantity, '0', 6) > 0 ? Decimal::trim($quantity) : '';
            $remaining = bcsub($remaining, $quantity, 6);
        }

        return $suggested;
    }

    /**
     * The page has a form per material and per batch, so errors go to the one that was submitted.
     *
     * @param  callable(): string  $action
     */
    private function perform(WorkOrder $order, string $errorBag, callable $action): RedirectResponse
    {
        try {
            $message = $action();
        } catch (ValidationException $exception) {
            throw $exception->errorBag($errorBag);
        }

        return redirect()->route('work-orders.materials', $order)->with('success', $message);
    }
}
