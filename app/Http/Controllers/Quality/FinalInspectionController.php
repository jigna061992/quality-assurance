<?php

namespace App\Http\Controllers\Quality;

use App\Http\Controllers\Controller;
use App\Http\Requests\Quality\StoreInspectionRequest;
use App\Models\Defect;
use App\Models\FinishedLot;
use App\Models\Inspection;
use App\Models\InspectionPlan;
use App\Models\InspectionResult;
use App\Services\FinalInspectionService;
use App\Support\Decimal;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

/**
 * Entering final inspection results. A lot waits here as soon as its pieces pass the last step.
 */
class FinalInspectionController extends Controller
{
    private const FORM_RELATIONS = ['item', 'workOrder.product', 'workOrder.steps', 'productionEntries', 'inspections', 'undecidedInspection', 'materials.batch', 'materials.item'];

    /**
     * Finished lots that wait for their final inspection, oldest first, and results that wait for
     * a decision of the Quality Manager.
     */
    public function pending(): View
    {
        $lots = FinishedLot::awaitingInspection()->with(['workOrder.product', 'productionEntries', 'inspections', 'undecidedInspection'])->orderBy('id')->paginate(25);

        return view('quality.pending', [
            'lots' => $lots,
            'plans' => InspectionPlan::active()->whereIn('item_id', $lots->pluck('item_id'))->get()->keyBy('item_id'),
            'undecided' => Inspection::awaitingApproval()->with(['workOrder.product', 'lot', 'inspector'])->oldest('id')->get(),
        ]);
    }

    public function create(FinishedLot $lot): View|RedirectResponse
    {
        $lot->load(self::FORM_RELATIONS);

        if (bccomp($lot->pendingQuantity(), '0', 6) <= 0 || $lot->undecidedInspection !== null) {
            return redirect()->route('quality.pending')->with('error', "{$lot->lot_number} of {$lot->workOrder->number()} has no pieces to inspect now.");
        }

        return $this->form($lot, null);
    }

    public function store(StoreInspectionRequest $request, FinishedLot $lot, FinalInspectionService $inspections): RedirectResponse
    {
        return $this->save($request, fn (array $data): Inspection => $inspections->record($lot, $data, $request->user()));
    }

    /**
     * A submitted result is never edited: this form records a new one for the same pieces.
     */
    public function correct(Inspection $inspection): View|RedirectResponse
    {
        $inspection->load(['results', 'defects', 'lot' => fn ($query) => $query->with(self::FORM_RELATIONS)]);

        if (! $inspection->isCompleted() || $inspection->lot->undecidedInspection !== null) {
            return redirect()->route('quality.inspections.show', $inspection)->with('error', 'This inspection cannot be corrected now.');
        }

        return $this->form($inspection->lot, $inspection);
    }

    public function storeCorrection(StoreInspectionRequest $request, Inspection $inspection, FinalInspectionService $inspections): RedirectResponse
    {
        return $this->save($request, fn (array $data): Inspection => $inspections->correct($inspection, $data, $request->user()));
    }

    /**
     * @param  Closure(array<string, mixed>): Inspection  $submit
     */
    private function save(StoreInspectionRequest $request, Closure $submit): RedirectResponse
    {
        $photo = $request->file('photo')?->store('inspections') ?: null;

        try {
            $inspection = $submit([...$request->safe()->except('photo'), 'photo_path' => $photo]);
        } catch (Throwable $exception) {
            if ($photo !== null) {
                Storage::delete($photo);
            }

            throw $exception;
        }

        $redirect = redirect()->route('quality.inspections.show', $inspection);

        if ($inspection->isAwaitingApproval()) {
            return $redirect->with('warning', 'A check failed, so the accepted pieces need the approval of the Quality Manager. Nothing was added to stock yet.');
        }

        return $redirect->with('success', sprintf(
            '%s: %s accepted, %s to rework, %s rejected. Only accepted pieces are in stock.',
            $inspection->number(),
            Decimal::trim($inspection->accepted_quantity),
            Decimal::trim($inspection->rework_quantity),
            Decimal::trim($inspection->rejected_quantity),
        ));
    }

    private function form(FinishedLot $lot, ?Inspection $original): View
    {
        $plan = InspectionPlan::active()->with('items')->where('item_id', $lot->item_id)->first();
        $quantity = $original?->inspected_quantity ?? $lot->pendingQuantity();

        return view('quality.inspect', [
            'lot' => $lot,
            'original' => $original,
            'plan' => $plan,
            'quantity' => $quantity,
            'values' => $original === null || $plan === null ? [] : $this->valuesOf($original, $plan),
            'defects' => Defect::active()->with('process')->orderBy('code')->get(),
        ]);
    }

    /**
     * The original result in the shape of the form, so that a correction starts from it.
     *
     * @return array<string, mixed>
     */
    private function valuesOf(Inspection $original, InspectionPlan $plan): array
    {
        $quantities = array_map(Decimal::trim(...), $original->only(['accepted_quantity', 'rework_quantity', 'rejected_quantity']));
        $results = $original->results->groupBy('parameter');

        return [
            ...$quantities,
            'rework_step_id' => $original->rework_step_id,
            'notes' => $original->notes,
            'custom_values' => $original->custom_values,
            'defects' => $original->defects->map(fn ($row): array => ['defect_id' => $row->defect_id, 'quantity' => Decimal::trim($row->quantity), 'reason' => $row->reason])->all(),
            'results' => $plan->items->mapWithKeys(fn ($item): array => [
                $item->id => $results->get($item->parameter, new Collection)->where('type', $item->type)
                    ->map(fn (InspectionResult $result): string => $result->isMeasured() ? Decimal::trim($result->measured_value) : (string) (int) $result->answer)->values()->all(),
            ])->all(),
        ];
    }
}
