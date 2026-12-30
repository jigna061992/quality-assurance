<?php

namespace App\Http\Controllers\Masters;

use App\Enums\MachineAvailability;
use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\ListMasterRecordsRequest;
use App\Http\Requests\Masters\MachineTypeRequest;
use App\Models\MachineGroup;
use App\Models\MachineType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MachineTypeController extends Controller
{
    public function index(ListMasterRecordsRequest $request): View
    {
        $filters = $request->validated();

        return view('masters.machine-types.index', [
            'machineTypes' => MachineType::matching($filters)
                ->with(['machineGroup', 'processes' => fn ($query) => $query->orderBy('code')])
                ->withCount('machines')
                ->when($filters['machine_group_id'] ?? null, fn ($query, $groupId) => $query->where('machine_group_id', $groupId))
                ->orderBy('code')
                ->paginate(25)
                ->withQueryString(),
            'machineGroups' => MachineGroup::orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new MachineType);
    }

    public function store(MachineTypeRequest $request): RedirectResponse
    {
        return $this->save(new MachineType(['created_by' => $request->user()->id]), $request);
    }

    public function edit(MachineType $machineType): View
    {
        return $this->form($machineType);
    }

    public function update(MachineTypeRequest $request, MachineType $machineType): RedirectResponse
    {
        return $this->save($machineType, $request);
    }

    public function toggleStatus(Request $request, MachineType $machineType): RedirectResponse
    {
        $machineType->toggleStatus($request->user());

        return back()->with('success', "{$machineType->label()} is now {$machineType->status->value}.");
    }

    private function save(MachineType $machineType, MachineTypeRequest $request): RedirectResponse
    {
        $machineType->fill([...$request->validated(), 'updated_by' => $request->user()->id])->save();

        return redirect()->route('machine-types.index')->with('success', "{$machineType->label()} was saved.");
    }

    private function form(MachineType $machineType): View
    {
        return view('masters.machine-types.form', [
            'machineType' => $machineType,
            'machineGroups' => MachineGroup::orderBy('name')->get(),
            'availabilities' => MachineAvailability::cases(),
        ]);
    }
}
