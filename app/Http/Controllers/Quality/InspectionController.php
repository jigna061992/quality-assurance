<?php

namespace App\Http\Controllers\Quality;

use App\Enums\InspectionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quality\DecideInspectionRequest;
use App\Models\Inspection;
use App\Services\FinalInspectionService;
use App\Support\Decimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Submitted inspections, including refused and corrected ones, and the decision of the Quality Manager.
 */
class InspectionController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(InspectionStatus::class)],
        ]);

        return view('quality.results', [
            'inspections' => Inspection::with(['workOrder.product', 'lot', 'defects.defect', 'inspector', 'reworkStep'])
                ->when($filters['search'] ?? null, fn ($query, string $term) => $query->whereHas('workOrder', fn ($query) => $query->search($term)))
                ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'statuses' => InspectionStatus::cases(),
        ]);
    }

    public function show(Inspection $inspection): View
    {
        return view('quality.show', [
            'inspection' => $inspection->load(['workOrder.product', 'lot.undecidedInspection', 'plan', 'results', 'defects.defect.process', 'inspector', 'reworkStep', 'decider', 'corrected', 'correction', 'stockEntries.batch', 'stockEntries.item']),
        ]);
    }

    public function photo(Inspection $inspection): StreamedResponse
    {
        abort_if($inspection->photo_path === null || Storage::missing($inspection->photo_path), 404);

        return Storage::response($inspection->photo_path, headers: ['X-Content-Type-Options' => 'nosniff']);
    }

    public function decide(DecideInspectionRequest $request, Inspection $inspection, FinalInspectionService $inspections): RedirectResponse
    {
        $isApproved = $request->validated('decision') === 'approve';
        $inspection = $inspections->decide($inspection, $isApproved, $request->validated('reason'), $request->user());

        return redirect()->route('quality.inspections.show', $inspection)->with('success', $isApproved
            ? "{$inspection->number()} was approved: ".Decimal::trim($inspection->accepted_quantity).' accepted.'
            : "{$inspection->number()} was not approved. The pieces wait for a new inspection.");
    }
}
