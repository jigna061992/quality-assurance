<?php

namespace App\Http\Controllers\WorkOrders;

use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\WorkOrders\AssignStepRequest;
use App\Http\Requests\WorkOrders\ListWorkOrdersRequest;
use App\Http\Requests\WorkOrders\StoreProductionEntryRequest;
use App\Models\Machine;
use App\Models\ProductionEntry;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderStep;
use App\Services\WorkOrders\ProductionEntryService;
use App\Services\WorkOrders\WorkOrderService;
use App\Support\Decimal;
use App\Support\ProductionFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductionProgressController extends Controller
{
    /**
     * Shop floor: the steps of the open orders. Operators only see the steps assigned to them.
     */
    public function index(ListWorkOrdersRequest $request): View
    {
        $user = $request->user();
        $onlyOwn = $user->cannot('work_orders.view');
        $orders = WorkOrder::with(['product', 'steps.machine', 'steps.operator', 'productionEntries', 'lots.productionEntries', 'lots.inspections'])
            ->whereIn('status', WorkOrderStatus::OPEN_FOR_PRODUCTION)
            ->when($onlyOwn, fn ($query) => $query->whereHas('steps', fn ($query) => $query->where('operator_id', $user->id)))
            ->when($request->validated('search'), fn ($query, string $term) => $query->search($term))
            ->orderBy('due_date')
            ->paginate(10)
            ->withQueryString();

        return view('work-orders.progress', [
            'orders' => $orders,
            'flows' => $orders->getCollection()->mapWithKeys(fn (WorkOrder $order): array => [$order->id => new ProductionFlow($order)]),
            'onlyOwn' => $onlyOwn,
        ]);
    }

    public function create(Request $request, WorkOrderStep $step): View
    {
        abort_unless($step->canBeRecordedBy($request->user()), 403);

        $order = $step->workOrder->load(['product', ...WorkOrder::FLOW_RELATIONS]);

        return view('work-orders.progress-entry', [
            'order' => $order,
            'step' => $order->steps->find($step->id),
            'flow' => new ProductionFlow($order),
            'entries' => $step->productionEntries()->with(['operator', 'machine', 'finishedLot', 'reversal'])->latest('id')->limit(10)->get(),
            'machines' => Machine::active()->with('machineType')->orderBy('code')->get()->filter($step->accepts(...)),
            'operators' => $request->user()->can('work_orders.manage_progress') ? User::permission('work_orders.record_progress')->orderBy('name')->get() : null,
        ]);
    }

    public function store(StoreProductionEntryRequest $request, WorkOrderStep $step, ProductionEntryService $entries): RedirectResponse
    {
        $lots = $entries->record($step, $request->validated(), $request->user())
            ->load('finishedLot')
            ->filter(fn (ProductionEntry $entry): bool => $entry->finishedLot !== null)
            ->map(fn (ProductionEntry $entry): string => Decimal::trim($entry->accepted_quantity)." in {$entry->finishedLot->lot_number}")
            ->join(' and ');

        return redirect()->route('work-orders.progress.create', $step)
            ->with('success', $lots === '' ? 'The progress was recorded.' : "The progress was recorded: {$lots}. Waiting for final inspection.");
    }

    public function reverse(Request $request, ProductionEntry $entry, ProductionEntryService $entries): RedirectResponse
    {
        $input = $request->validateWithBag("reverse-{$entry->id}", ['reason' => ['required', 'string', 'max:1000']]);
        $entries->reverse($entry, $input['reason'], $request->user());

        return redirect()->to(route('work-orders.show', $entry->work_order_id).'#progress')->with('success', 'The entry was reversed. Both entries stay in the history.');
    }

    public function assign(AssignStepRequest $request, WorkOrderStep $step, WorkOrderService $workOrders): RedirectResponse
    {
        $workOrders->assign($step, $request->validated(), $request->user());

        return redirect()->to(route('work-orders.show', $step->work_order_id).'#routing')->with('success', "{$step->process_name} was assigned.");
    }
}
