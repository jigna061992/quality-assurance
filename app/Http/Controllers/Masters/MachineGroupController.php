<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\ListMasterRecordsRequest;
use App\Http\Requests\Masters\MachineGroupRequest;
use App\Models\MachineGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MachineGroupController extends Controller
{
    public function index(ListMasterRecordsRequest $request): View
    {
        return view('masters.machine-groups.index', [
            'machineGroups' => MachineGroup::matching($request->validated())
                ->withCount(['machineTypes', 'machines'])
                ->orderBy('name')
                ->paginate(25)
                ->withQueryString(),
        ]);
    }

    public function create(): View
    {
        return view('masters.machine-groups.form', ['machineGroup' => new MachineGroup]);
    }

    public function store(MachineGroupRequest $request): RedirectResponse
    {
        return $this->save(new MachineGroup(['created_by' => $request->user()->id]), $request);
    }

    public function edit(MachineGroup $machineGroup): View
    {
        return view('masters.machine-groups.form', ['machineGroup' => $machineGroup]);
    }

    public function update(MachineGroupRequest $request, MachineGroup $machineGroup): RedirectResponse
    {
        return $this->save($machineGroup, $request);
    }

    public function toggleStatus(Request $request, MachineGroup $machineGroup): RedirectResponse
    {
        $machineGroup->toggleStatus($request->user());

        return back()->with('success', "{$machineGroup->label()} is now {$machineGroup->status->value}.");
    }

    private function save(MachineGroup $machineGroup, MachineGroupRequest $request): RedirectResponse
    {
        $machineGroup->fill([...$request->validated(), 'updated_by' => $request->user()->id])->save();

        return redirect()->route('machine-groups.index')->with('success', "{$machineGroup->label()} was saved.");
    }
}
