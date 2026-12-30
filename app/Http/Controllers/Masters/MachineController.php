<?php

namespace App\Http\Controllers\Masters;

use App\Enums\MachineAvailability;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Planning\ScheduleController;
use App\Http\Requests\Masters\ListMasterRecordsRequest;
use App\Http\Requests\Masters\MachineRequest;
use App\Models\Machine;
use App\Models\MachineGroup;
use App\Models\MachineType;
use App\Services\Planning\ScheduleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MachineController extends Controller
{
    public function __construct(private ScheduleService $schedule) {}

    public function index(ListMasterRecordsRequest $request): View
    {
        $filters = $request->validated();

        return view('masters.machines.index', [
            'machines' => Machine::matching($filters)
                ->with('machineType.machineGroup')
                ->when($filters['machine_group_id'] ?? null, fn ($query, $groupId) => $query
                    ->whereHas('machineType', fn ($query) => $query->where('machine_group_id', $groupId)))
                ->orderBy('code')
                ->paginate(25)
                ->withQueryString(),
            'machineGroups' => MachineGroup::orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Machine);
    }

    public function store(MachineRequest $request): RedirectResponse
    {
        return $this->save(new Machine(['created_by' => $request->user()->id]), $request);
    }

    public function edit(Machine $machine): View
    {
        return $this->form($machine);
    }

    public function update(MachineRequest $request, Machine $machine): RedirectResponse
    {
        return $this->save($machine, $request);
    }

    public function toggleStatus(Request $request, Machine $machine): RedirectResponse
    {
        $affected = $this->schedule->changeResources(fn () => $machine->toggleStatus($request->user()), $machine->id, $request->user());

        return $this->withAffectedJobs(back()->with('success', "{$machine->label()} is now {$machine->status->value}."), $affected);
    }

    public function destroy(Machine $machine): RedirectResponse
    {
        if ($machine->isReferenced()) {
            return back()->with('error', "{$machine->label()} is used by a BOM, work order or schedule and cannot be deleted. Deactivate it instead.");
        }

        $machine->delete();

        return redirect()->route('machines.index')->with('success', "{$machine->label()} was deleted.");
    }

    private function save(Machine $machine, MachineRequest $request): RedirectResponse
    {
        $machine->fill([...$request->validated(), 'updated_by' => $request->user()->id]);
        $affected = $this->schedule->changeResources($machine->save(...), $machine->id, $request->user());

        return $this->withAffectedJobs(redirect()->route('machines.index')->with('success', "{$machine->label()} was saved."), $affected);
    }

    private function withAffectedJobs(RedirectResponse $response, int $affected): RedirectResponse
    {
        return $affected === 0 ? $response : $response->with('warning', ScheduleController::affectedMessage($affected));
    }

    private function form(Machine $machine): View
    {
        return view('masters.machines.form', [
            'machine' => $machine,
            'machineTypes' => MachineType::with('machineGroup')->orderBy('name')->get()->groupBy('machineGroup.name')->sortKeys(),
            'availabilities' => MachineAvailability::cases(),
        ]);
    }
}
