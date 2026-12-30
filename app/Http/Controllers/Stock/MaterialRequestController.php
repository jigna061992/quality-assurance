<?php

namespace App\Http\Controllers\Stock;

use App\Enums\ItemType;
use App\Enums\MaterialRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\ListStockRequest;
use App\Http\Requests\Stock\StoreMaterialRequestRequest;
use App\Models\Bom;
use App\Models\Item;
use App\Models\MaterialRequest;
use App\Services\MaterialRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MaterialRequestController extends Controller
{
    public function __construct(private MaterialRequestService $materialRequests) {}

    public function index(ListStockRequest $request): View
    {
        $filters = $request->validated();

        return view('material-requests.index', [
            'materialRequests' => MaterialRequest::with(['item', 'bom.product', 'requester'])
                ->when($filters['search'] ?? null, fn ($query, string $term) => $query->whereHas('item', fn ($query) => $query->matching(['search' => $term])))
                ->when($filters['request_status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'statuses' => MaterialRequestStatus::cases(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('material-requests.create', [
            'materials' => Item::withStockLevels()->active()->where('type', ItemType::Material)->orderBy('code')->get(),
            'boms' => Bom::with('product')->latest('id')->get(),
            'selectedItemId' => $request->integer('item_id'),
        ]);
    }

    /**
     * Also used by the dialog on the BOM form, which asks for JSON.
     */
    public function store(StoreMaterialRequestRequest $request): RedirectResponse|JsonResponse
    {
        $materialRequest = $this->materialRequests->create($request->validated(), $request->user());

        return $request->expectsJson()
            ? response()->json(['data' => ['id' => $materialRequest->id, 'number' => $materialRequest->number(), 'status' => $materialRequest->status->value]], 201)
            : redirect()->route('material-requests.show', $materialRequest)->with('success', "{$materialRequest->number()} was saved. Stock changes only when the material is received.");
    }

    public function show(Request $request, MaterialRequest $materialRequest): View
    {
        $materialRequest->load(['item', 'bom.product', 'requester', 'batches']);

        return view('material-requests.show', [
            'materialRequest' => $materialRequest,
            'allowedStatuses' => $materialRequest->status->changeableBy($request->user()),
        ]);
    }

    public function updateStatus(Request $request, MaterialRequest $materialRequest): RedirectResponse
    {
        $input = $request->validate(['status' => ['required', Rule::enum(MaterialRequestStatus::class)]]);
        $status = MaterialRequestStatus::from($input['status']);
        $this->materialRequests->changeStatus($materialRequest, $status, $request->user());

        return redirect()->route('material-requests.show', $materialRequest)->with('success', "{$materialRequest->number()} is now {$status->label()}.");
    }
}
