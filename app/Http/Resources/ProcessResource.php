<?php

namespace App\Http\Resources;

use App\Models\Machine;
use App\Models\MachineGroup;
use App\Models\MachineType;
use App\Models\Process;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A process with its default times and selectable machines. Load it with Process::withSelectableMachines().
 *
 * @mixin Process
 */
class ProcessResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $suggestedType = $this->suggestedMachineType();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'status' => $this->status->value,
            'default_machine_group_id' => $suggestedType?->machine_group_id,
            'default_machine_type_id' => $suggestedType?->id,
            'default_machine_id' => $suggestedType?->machines->firstWhere('id', $this->default_machine_id)?->id,
            'default_setup_minutes' => $this->default_setup_minutes,
            'default_run_minutes_per_piece' => $this->default_run_minutes_per_piece,
            'is_batch_process' => $this->is_batch_process,
            'default_batch_minutes' => $this->default_batch_minutes,
            'time_unit' => $this->time_unit,
            'inspection_required' => $this->inspection_required,
            'inspection_notes' => $this->inspection_notes,
            'machine_groups' => $this->machineGroups()->map(fn (MachineGroup $group): array => $group->only(['id', 'code', 'name']))->all(),
            'machine_types' => $this->machineTypes->map(fn (MachineType $type): array => [
                ...$type->only(['id', 'code', 'name', 'machine_group_id']),
                'machines' => $type->machines->map(fn (Machine $machine): array => [
                    ...$machine->only(['id', 'code', 'name']),
                    'availability' => $machine->availability->value,
                ])->all(),
            ])->all(),
        ];
    }
}
