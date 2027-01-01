@use('App\Support\Decimal')
<x-layouts.app :title="$process->exists ? 'Edit '.$process->label() : 'New process'">
    <x-page-header subtitle="Changing default times affects only steps added later. Existing BOM routings keep their times." />
    <x-masters.form :record="$process" prefix="processes">
        <x-form-field label="Category (optional)" name="category" hint="For example Cutting, Joining or Finishing." class="col-span-full">
            <input class="field" id="category" name="category" list="categories" value="{{ old('category', $process->category) }}" maxlength="100" autocomplete="off" @error('category') aria-invalid="true" @enderror>
            <datalist id="categories">
                @foreach ($categories as $category)
                    <option value="{{ $category }}"></option>
                @endforeach
            </datalist>
        </x-form-field>
        <x-form-field label="Default setup time (minutes)" name="default_setup_minutes">
            <input class="field" id="default_setup_minutes" name="default_setup_minutes" inputmode="decimal" required value="{{ old('default_setup_minutes', Decimal::trim($process->default_setup_minutes ?? '0')) }}" @error('default_setup_minutes') aria-invalid="true" @enderror>
        </x-form-field>
        <x-form-field label="Default run time (minutes per piece)" name="default_run_minutes_per_piece">
            <input class="field" id="default_run_minutes_per_piece" name="default_run_minutes_per_piece" inputmode="decimal" required value="{{ old('default_run_minutes_per_piece', Decimal::trim($process->default_run_minutes_per_piece ?? '0')) }}" @error('default_run_minutes_per_piece') aria-invalid="true" @enderror>
        </x-form-field>
        <x-form-field label="Default batch time (minutes)" name="default_batch_minutes" hint="Leave empty if there is no standard. Batch processes then need a time on each BOM.">
            <input class="field" id="default_batch_minutes" name="default_batch_minutes" inputmode="decimal" value="{{ old('default_batch_minutes', $process->default_batch_minutes === null ? '' : Decimal::trim($process->default_batch_minutes)) }}" @error('default_batch_minutes') aria-invalid="true" @enderror>
        </x-form-field>
        <div class="flex flex-col justify-center gap-2 text-sm">
            @foreach (['is_batch_process' => 'Parts are processed in batches', 'inspection_required' => 'Inspection required'] as $name => $label)
                <label class="flex items-center gap-2">
                    <input type="hidden" name="{{ $name }}" value="0">
                    <input type="checkbox" class="size-4 accent-accent" name="{{ $name }}" value="1" @checked(old($name, $process->$name))>
                    {{ $label }}
                </label>
            @endforeach
        </div>

        <x-form-field label="Default machine type" name="default_machine_type_id" hint="Suggested for new BOM steps. It must be one of the compatible types below.">
            <select class="field" id="default_machine_type_id" name="default_machine_type_id" @error('default_machine_type_id') aria-invalid="true" @enderror>
                <option value="">First compatible type</option>
                @foreach ($machineGroups as $group)
                    <optgroup label="{{ $group->name }}">
                        @foreach ($group->machineTypes as $type)
                            <option value="{{ $type->id }}" @selected(old('default_machine_type_id', $process->default_machine_type_id) == $type->id)>{{ $type->name }}{{ $type->isActive() ? '' : ' (inactive)' }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </x-form-field>
        <x-form-field label="Default machine (optional)" name="default_machine_id">
            <select class="field" id="default_machine_id" name="default_machine_id" @error('default_machine_id') aria-invalid="true" @enderror>
                <option value="">No default machine</option>
                @foreach ($machineGroups->flatMap->machineTypes as $type)
                    @if ($type->machines->isNotEmpty())
                        <optgroup label="{{ $type->name }}">
                            @foreach ($type->machines as $machine)
                                <option value="{{ $machine->id }}" @selected(old('default_machine_id', $process->default_machine_id) == $machine->id)>{{ $machine->label() }}</option>
                            @endforeach
                        </optgroup>
                    @endif
                @endforeach
            </select>
        </x-form-field>
        <x-form-field label="Inspection notes (optional)" name="inspection_notes" class="col-span-full">
            <textarea class="field" id="inspection_notes" name="inspection_notes" rows="2" maxlength="2000" @error('inspection_notes') aria-invalid="true" @enderror>{{ old('inspection_notes', $process->inspection_notes) }}</textarea>
        </x-form-field>

        <x-slot:extra>
            <x-panel title="Compatible machine types">
                <div class="flex flex-col gap-4 p-4">
                    @error('machine_type_ids')
                        <p class="text-sm text-danger">{{ $message }}</p>
                    @enderror
                    <p class="text-sm text-muted">@term('Only these types, their groups and their machines can be selected for this process on a BOM.')</p>
                    <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($machineGroups as $group)
                            <fieldset class="flex flex-col gap-1.5 text-sm">
                                <legend class="pb-1 font-medium">{{ $group->name }}</legend>
                                @foreach ($group->machineTypes as $type)
                                    <label class="flex items-start gap-2">
                                        <input type="checkbox" class="mt-0.5 size-4 shrink-0 accent-accent" name="machine_type_ids[]" value="{{ $type->id }}" @checked(in_array($type->id, old('machine_type_ids', session()->hasOldInput('code') ? [] : $selectedTypeIds)))>
                                        {{ $type->name }}{{ $type->isActive() ? '' : ' (inactive)' }}
                                    </label>
                                @endforeach
                            </fieldset>
                        @endforeach
                    </div>
                </div>
            </x-panel>
        </x-slot:extra>
    </x-masters.form>
</x-layouts.app>
