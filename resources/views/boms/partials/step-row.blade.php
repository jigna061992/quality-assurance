@php($field = "routing_steps.{$index}")
@php($input = "routing_steps[{$index}]")
<div data-step class="grid gap-x-6 gap-y-4 md:grid-cols-2" hidden>
    @if ($row['id'] ?? null)
        <input type="hidden" name="{{ $input }}[id]" value="{{ $row['id'] }}">
    @endif
    <div class="flex min-w-0 flex-col gap-4">
        <x-form-field label="Step number" :name="$field.'.step_number'">
            <input class="field" id="{{ $field }}.step_number" type="number" min="1" max="9999" name="{{ $input }}[step_number]" value="{{ $row['step_number'] ?? '' }}" required data-step-number @error($field.'.step_number') aria-invalid="true" @enderror>
        </x-form-field>
        <x-form-field label="Process" :name="$field.'.process_id'" :hint="($row['process_name'] ?? null) && ! ($row['process_id'] ?? null) ? 'Previously “'.$row['process_name'].'”. Select the matching process.' : null">
            <select class="field" id="{{ $field }}.process_id" name="{{ $input }}[process_id]" required data-process-select data-previous-name="{{ $row['process_name'] ?? '' }}" @error($field.'.process_id') aria-invalid="true" @enderror>
                <option value="">Select</option>
                @foreach ($processes as $process)
                    <option value="{{ $process->id }}" data-name="{{ $process->name }}" @selected(($row['process_id'] ?? null) == $process->id)>{{ $process->label() }}{{ $process->isActive() ? '' : ' (inactive)' }}</option>
                @endforeach
            </select>
            <p class="text-xs text-danger empty:hidden" role="alert" data-duplicate-message></p>
        </x-form-field>
        {{-- Options of the three machine selects come from the process catalog in resources/js/routing-steps.js. --}}
        <x-form-field label="Machine group" :name="$field.'.machine_group_id'">
            <select class="field" id="{{ $field }}.machine_group_id" name="{{ $input }}[machine_group_id]" required data-machine-group data-selected="{{ $row['machine_group_id'] ?? '' }}" @error($field.'.machine_group_id') aria-invalid="true" @enderror></select>
            <p class="text-xs text-warning" data-no-groups hidden>No active machine type is linked to this process. Link one in the Process Master first.</p>
        </x-form-field>
        <x-form-field label="Machine type (optional)" :name="$field.'.machine_type_id'">
            <select class="field" id="{{ $field }}.machine_type_id" name="{{ $input }}[machine_type_id]" data-machine-type data-selected="{{ $row['machine_type_id'] ?? '' }}" @error($field.'.machine_type_id') aria-invalid="true" @enderror></select>
        </x-form-field>
        <x-form-field label="Machine (optional)" :name="$field.'.machine_id'">
            <select class="field" id="{{ $field }}.machine_id" name="{{ $input }}[machine_id]" data-machine data-selected="{{ $row['machine_id'] ?? '' }}" @error($field.'.machine_id') aria-invalid="true" @enderror></select>
            <p class="text-xs text-muted" data-no-machines hidden>No compatible machine is registered yet. You can save the step without one.</p>
        </x-form-field>
    </div>
    <div class="flex min-w-0 flex-col gap-4">
        @foreach (['setup_minutes' => 'Setup time (minutes)', 'run_minutes_per_piece' => 'Run time (minutes per piece)', 'batch_minutes' => 'Batch time (minutes)'] as $name => $label)
            <x-form-field :label="$label" :name="$field.'.'.$name">
                <input class="field" id="{{ $field }}.{{ $name }}" name="{{ $input }}[{{ $name }}]" value="{{ $row[$name] ?? '' }}" inputmode="decimal" data-minutes="{{ $name }}" @error($field.'.'.$name) aria-invalid="true" @enderror>
            </x-form-field>
        @endforeach
        <x-form-field label="Operation description (optional)" :name="$field.'.operation_description'">
            <textarea class="field" id="{{ $field }}.operation_description" name="{{ $input }}[operation_description]" rows="2" maxlength="1000" @error($field.'.operation_description') aria-invalid="true" @enderror>{{ $row['operation_description'] ?? '' }}</textarea>
        </x-form-field>
        <label class="flex items-center gap-2 text-sm font-medium">
            <input type="hidden" name="{{ $input }}[inspection_required]" value="0">
            <input type="checkbox" class="size-4 accent-accent" name="{{ $input }}[inspection_required]" value="1" data-inspection @checked($row['inspection_required'] ?? false)>
            Inspection required
        </label>
    </div>
</div>
