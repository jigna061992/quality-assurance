<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\ListMasterRecordsRequest;
use App\Http\Requests\Masters\ProcessRequest;
use App\Models\MachineGroup;
use App\Models\Process;
use App\Services\ProcessMasterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProcessController extends Controller
{
    public function __construct(private ProcessMasterService $processes) {}

    public function index(ListMasterRecordsRequest $request): View
    {
        $filters = $request->validated();

        return view('masters.processes.index', [
            'processes' => Process::matching($filters)
                ->with('machineTypes.machineGroup')
                ->when($filters['machine_group_id'] ?? null, fn ($query, $groupId) => $query
                    ->whereHas('machineTypes', fn ($query) => $query->where('machine_group_id', $groupId)))
                ->orderBy('code')
                ->paginate(25)
                ->withQueryString(),
            'machineGroups' => MachineGroup::orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Process);
    }

    public function store(ProcessRequest $request): RedirectResponse
    {
        return $this->save(new Process, $request);
    }

    public function edit(Process $process): View
    {
        return $this->form($process);
    }

    public function update(ProcessRequest $request, Process $process): RedirectResponse
    {
        return $this->save($process, $request);
    }

    public function toggleStatus(Request $request, Process $process): RedirectResponse
    {
        $process->toggleStatus($request->user());

        return back()->with('success', "{$process->label()} is now {$process->status->value}.");
    }

    private function save(Process $process, ProcessRequest $request): RedirectResponse
    {
        $this->processes->save($process, $request->safe()->except('machine_type_ids'), $request->validated('machine_type_ids'), $request->user());

        return redirect()->route('processes.index')->with('success', "{$process->label()} was saved.");
    }

    private function form(Process $process): View
    {
        return view('masters.processes.form', [
            'process' => $process,
            'categories' => Process::whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'selectedTypeIds' => $process->machineTypes->modelKeys(),
            'machineGroups' => MachineGroup::with([
                'machineTypes' => fn ($query) => $query->orderBy('code'),
                'machineTypes.machines' => fn ($query) => $query->active()->orderBy('code'),
            ])
                ->has('machineTypes')
                ->orderBy('name')
                ->get(),
        ]);
    }
}
