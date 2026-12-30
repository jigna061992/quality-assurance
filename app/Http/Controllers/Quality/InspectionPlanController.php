<?php

namespace App\Http\Controllers\Quality;

use App\Enums\ParameterType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\ListMasterRecordsRequest;
use App\Http\Requests\Quality\InspectionPlanRequest;
use App\Models\InspectionPlan;
use App\Models\Item;
use App\Services\InspectionPlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InspectionPlanController extends Controller
{
    public function __construct(private InspectionPlanService $plans) {}

    public function index(ListMasterRecordsRequest $request): View
    {
        return view('quality.inspection-plans.index', [
            'plans' => InspectionPlan::matching($request->validated())->with(['item', 'items'])->orderBy('code')->paginate(25)->withQueryString(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new InspectionPlan);
    }

    public function store(InspectionPlanRequest $request): RedirectResponse
    {
        return $this->save(new InspectionPlan(['created_by' => $request->user()->id]), $request);
    }

    public function edit(InspectionPlan $inspectionPlan): View
    {
        return $this->form($inspectionPlan->load('items'));
    }

    public function update(InspectionPlanRequest $request, InspectionPlan $inspectionPlan): RedirectResponse
    {
        return $this->save($inspectionPlan, $request);
    }

    public function toggleStatus(Request $request, InspectionPlan $inspectionPlan): RedirectResponse
    {
        $this->plans->toggleStatus($inspectionPlan, $request->user());

        return back()->with('success', "{$inspectionPlan->label()} is now {$inspectionPlan->status->value}.");
    }

    private function save(InspectionPlan $plan, InspectionPlanRequest $request): RedirectResponse
    {
        $this->plans->save($plan, $request->validated(), $request->user());

        return redirect()->route('quality.inspection-plans.index')->with('success', "{$plan->label()} was saved.");
    }

    private function form(InspectionPlan $plan): View
    {
        return view('quality.inspection-plans.form', [
            'plan' => $plan,
            'products' => Item::products()->orderBy('code')->get(),
            'types' => ParameterType::cases(),
        ]);
    }
}
