<?php

namespace App\View\Components;

use App\Enums\RecordStatus;
use App\Models\Machine;
use App\Models\MachineGroup;
use App\Models\MachineType;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\Component;

/**
 * "Add New Process" dialog of the BOM routing. Rendered only for users who may manage processes.
 */
class ProcessModal extends Component
{
    public function shouldRender(): bool
    {
        return Gate::allows('processes.manage');
    }

    public function render(): View
    {
        $groups = MachineGroup::active()
            ->whereHas('machineTypes', fn ($query) => $query->active())
            ->with([
                'machineTypes' => fn ($query) => $query->active()->orderBy('code'),
                'machineTypes.machines' => fn ($query) => $query->active()->orderBy('code'),
            ])
            ->orderBy('name')
            ->get();

        return view('components.process-modal', [
            'statuses' => RecordStatus::cases(),
            'machineGroups' => $groups,
            'machineCatalog' => $groups->flatMap->machineTypes->map(fn (MachineType $type): array => [
                'id' => $type->id,
                'machine_group_id' => $type->machine_group_id,
                'label' => $type->label(),
                'machines' => $type->machines->map(fn (Machine $machine): array => ['id' => $machine->id, 'label' => $machine->label()])->all(),
            ])->values()->all(),
        ]);
    }
}
