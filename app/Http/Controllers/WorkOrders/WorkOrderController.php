<?php

namespace App\Http\Controllers\WorkOrders;

use App\Enums\WorkOrderPriority;
use App\Enums\WorkOrderStatus;
use App\Enums\WorkOrderType;
use App\Http\Controllers\Controller;
use App\Http\Requests\WorkOrders\ChangeStatusRequest;
use App\Http\Requests\WorkOrders\ListWorkOrdersRequest;
use App\Http\Requests\WorkOrders\PreviewWorkOrderRequest;
use App\Http\Requests\WorkOrders\StoreWorkOrderRequest;
use App\Models\Item;
use App\Models\Machine;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderStatusLog;
use App\Services\WorkOrders\MaterialBalances;
use App\Services\WorkOrders\MaterialRequirementService;
use App\Services\WorkOrders\WorkOrderService;
use App\Support\ProductionFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkOrderController extends Controller
{
    public function __construct(private WorkOrderService $workOrders, private MaterialRequirementService $requirements) {}

    public function index(ListWorkOrdersRequest $request): View
    {
        $filters = $request->validated();
        $orders = WorkOrder::with(['product', 'bom.product', ...WorkOrder::FLOW_RELATIONS])
            ->when($filters['search'] ?? null, fn ($query, string $term) => $query->search($term))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['customer'] ?? null, fn ($query, string $customer) => $query->where('customer_name', $customer))
            ->when($filters['product_id'] ?? null, fn ($query, string $productId) => $query->where('product_id', $productId))
            ->when($filters['due_until'] ?? null, fn ($query, string $date) => $query->where('due_date', '<=', $date))
            ->when($filters['late'] ?? false, fn ($query) => $query->late())
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('work-orders.index', [
            'orders' => $orders,
            'progress' => $orders->getCollection()->mapWithKeys(fn (WorkOrder $order): array => [$order->id => (new ProductionFlow($order))->percent()]),
            'statuses' => WorkOrderStatus::cases(),
            'customers' => WorkOrder::whereNotNull('customer_name')->distinct()->orderBy('customer_name')->pluck('customer_name'),
            'products' => Item::whereIn('id', WorkOrder::select('product_id'))->orderBy('code')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new WorkOrder([
            'order_type' => WorkOrderType::Customer, 'priority' => WorkOrderPriority::Normal, 'start_date' => today(), 'extra_quantity' => '0',
        ]));
    }

    public function store(StoreWorkOrderRequest $request): RedirectResponse
    {
        $order = $this->workOrders->create($request->validated(), $request->user());

        return redirect()->route('work-orders.show', $order)->with('success', "{$order->number()} was saved as a draft. Check the materials, then release it.");
    }

    public function edit(WorkOrder $workOrder): View|RedirectResponse
    {
        return $workOrder->isDraft()
            ? $this->form($workOrder)
            : redirect()->route('work-orders.show', $workOrder)->with('error', 'Only a draft can be edited.');
    }

    public function update(StoreWorkOrderRequest $request, WorkOrder $workOrder): RedirectResponse
    {
        $this->workOrders->updateDraft($workOrder, $request->validated(), $request->user());

        return redirect()->route('work-orders.show', $workOrder)->with('success', "{$workOrder->number()} was saved.");
    }

    /**
     * Part of the form page: active BOM, routing and material of the selected product.
     */
    public function preview(PreviewWorkOrderRequest $request): View
    {
        return view('work-orders.partials.bom-preview', $this->bomPreview((int) $request->validated('product_id'), $request->validated('planned_quantity')));
    }

    public function show(WorkOrder $workOrder, MaterialBalances $balances): View
    {
        $workOrder->load([
            'product', 'bom.product', 'creator', 'materials.item', 'steps.machine', 'steps.operator',
            'productionEntries.step', 'productionEntries.reworkStep', 'productionEntries.reworkLot', 'productionEntries.finishedLot', 'productionEntries.machine', 'productionEntries.operator', 'productionEntries.creator', 'productionEntries.reversal',
            'lots.productionEntries', 'lots.materials.batch', 'lots.materials.item', 'lots.inspections.defects.defect', 'lots.inspections.inspector', 'lots.inspections.reworkStep',
        ]);

        return view('work-orders.show', [
            'order' => $workOrder,
            'flow' => new ProductionFlow($workOrder),
            'balances' => $balances->of($workOrder),
            'stockEntries' => $workOrder->stockEntries()->with(['item', 'batch', 'creator'])->orderByDesc('id')->get(),
            'logs' => $workOrder->statusLogs()->with('user')->latest('id')->get(),
            'preview' => $workOrder->isDraft() ? $this->bomPreview($workOrder->product_id, $workOrder->planned_quantity) : null,
            'nextStatuses' => $workOrder->status->nextStatuses($workOrder->status_before_hold),
            'blockers' => collect($workOrder->status->nextStatuses($workOrder->status_before_hold))
                ->mapWithKeys(fn (WorkOrderStatus $status): array => [$status->value => $this->workOrders->blockers($workOrder, $status)]),
            'machines' => Machine::active()->with('machineType')->orderBy('code')->get(),
            'operators' => User::permission('work_orders.record_progress')->orderBy('name')->get(),
        ]);
    }

    public function release(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $input = $request->validate(['bom_id' => ['required', 'integer'], 'shortage_reason' => ['nullable', 'string', 'max:1000']]);
        $this->workOrders->release($workOrder, (int) $input['bom_id'], $input['shortage_reason'] ?? null, $request->user());

        return redirect()->route('work-orders.show', $workOrder)->with('success', "{$workOrder->number()} is released. Its BOM and routing are now fixed.");
    }

    public function updateStatus(ChangeStatusRequest $request, WorkOrder $workOrder): RedirectResponse
    {
        $status = WorkOrderStatus::from($request->validated('status'));
        $this->workOrders->changeStatus($workOrder, $status, $request->validated('reason'), $request->user());

        return redirect()->route('work-orders.show', $workOrder)->with('success', "{$workOrder->number()} is now {$status->label()}.");
    }

    /**
     * Status changes of all work orders, newest first.
     */
    public function history(ListWorkOrdersRequest $request): View
    {
        $filters = $request->validated();

        return view('work-orders.history', [
            'logs' => WorkOrderStatusLog::with(['workOrder.product', 'user'])
                ->when($filters['search'] ?? null, fn ($query, string $term) => $query->whereHas('workOrder', fn ($query) => $query->search($term)))
                ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('to_status', $status))
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'statuses' => WorkOrderStatus::cases(),
        ]);
    }

    private function form(WorkOrder $order): View
    {
        return view('work-orders.form', [
            'order' => $order,
            'types' => WorkOrderType::cases(),
            'priorities' => WorkOrderPriority::cases(),
            'products' => Item::products()->active()->whereHas('activeBom')->with('activeBom')->orderBy('code')->get(),
        ]);
    }

    /**
     * Data of the bom-preview partial.
     *
     * @return array<string, mixed>
     */
    private function bomPreview(int $productId, ?string $plannedQuantity): array
    {
        try {
            $bom = $this->workOrders->activeBomOf($productId);
        } catch (ValidationException $exception) {
            return ['problem' => $exception->getMessage()];
        }

        $bom->load(['routingSteps.machineGroup', 'routingSteps.machineType', 'items.item', 'items.routingStep']);
        $availability = $plannedQuantity === null ? null : $this->requirements->availability($bom, $plannedQuantity);

        return [
            'problem' => null,
            'bom' => $bom,
            'plannedQuantity' => $plannedQuantity,
            'lines' => $plannedQuantity === null ? null : $this->requirements->lines($bom, $plannedQuantity),
            'availability' => $availability,
            'isShort' => $availability !== null && $this->requirements->isShort($availability),
        ];
    }
}
