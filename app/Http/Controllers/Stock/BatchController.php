<?php

namespace App\Http\Controllers\Stock;

use App\Enums\BatchStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\ListStockRequest;
use App\Http\Requests\Stock\StoreAdjustmentRequest;
use App\Http\Requests\Stock\StoreReturnRequest;
use App\Http\Requests\Stock\UpdateBatchStatusRequest;
use App\Models\MaterialBatch;
use App\Services\MaterialStockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BatchController extends Controller
{
    public function __construct(private MaterialStockService $stock) {}

    public function index(ListStockRequest $request): View
    {
        $filters = $request->validated();

        return view('stock.batches', [
            'batches' => MaterialBatch::with('item')
                ->when($filters['search'] ?? null, fn ($query, string $term) => $query->where(fn ($query) => $query
                    ->whereLike('batch_number', "%{$term}%")
                    ->orWhereHas('item', fn ($query) => $query->matching(['search' => $term]))))
                ->when($filters['batch_status'] ?? null, fn ($query, string $status) => $query->withCurrentStatus(BatchStatus::from($status)))
                ->when($filters['expiring'] ?? false, fn ($query) => $query
                    ->where('available_quantity', '>', 0)
                    ->whereBetween('expiry_date', [today()->toDateString(), today()->addDays(MaterialBatch::EXPIRY_WARNING_DAYS)->endOfDay()]))
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'statuses' => BatchStatus::cases(),
        ]);
    }

    public function show(Request $request, MaterialBatch $batch): View
    {
        $batch->load(['item', 'creator', 'materialRequest']);

        return view('stock.batch', [
            'batch' => $batch,
            'entries' => $batch->entries()->with('creator')->latest('id')->paginate(20),
            'issuedQuantity' => $this->stock->issuedQuantity($batch),
            'returnableQuantity' => $this->stock->returnableQuantity($batch),
            'allowedStatuses' => $batch->quality_status->changeableBy($request->user()),
        ]);
    }

    public function updateStatus(UpdateBatchStatusRequest $request, MaterialBatch $batch): RedirectResponse
    {
        return $this->perform($batch, 'quality', function () use ($request, $batch): string {
            $status = BatchStatus::from($request->validated('quality_status'));
            $this->stock->changeStatus($batch, $status, $request->movement(), $request->user());

            return "Batch {$batch->batch_number} is now {$status->label()}.";
        });
    }

    public function storeReturn(StoreReturnRequest $request, MaterialBatch $batch): RedirectResponse
    {
        return $this->perform($batch, 'return', function () use ($request, $batch): string {
            $this->stock->returnToBatch($batch, $request->validated('quantity'), $request->movement(), $request->user());

            return 'The return was recorded.';
        });
    }

    public function storeAdjustment(StoreAdjustmentRequest $request, MaterialBatch $batch): RedirectResponse
    {
        return $this->perform($batch, 'adjustment', function () use ($request, $batch): string {
            $this->stock->adjust($batch, $request->signedQuantity(), $request->movement(), $request->user());

            return 'The adjustment was recorded.';
        });
    }

    /**
     * The batch page has several forms, so errors go to the one that was submitted.
     *
     * @param  callable(): string  $action
     */
    private function perform(MaterialBatch $batch, string $errorBag, callable $action): RedirectResponse
    {
        try {
            $message = $action();
        } catch (ValidationException $exception) {
            throw $exception->errorBag($errorBag);
        }

        return redirect()->route('stock.batches.show', $batch)->with('success', $message);
    }
}
