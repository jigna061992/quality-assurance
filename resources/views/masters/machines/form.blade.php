<x-layouts.app :title="$machine->exists ? 'Edit '.$machine->label() : 'New machine'">
    <x-page-header subtitle="A physical machine installed in the factory." />
    <x-masters.form :record="$machine" prefix="machines">
        <x-form-field label="Machine type" name="machine_type_id" hint="The type determines the machine group." class="col-span-full">
            <select class="field" id="machine_type_id" name="machine_type_id" required data-machine-type-defaults @error('machine_type_id') aria-invalid="true" @enderror>
                <option value="">Select</option>
                @foreach ($machineTypes as $groupName => $types)
                    <optgroup label="{{ $groupName }}">
                        @foreach ($types as $type)
                            <option value="{{ $type->id }}" data-availability="{{ $type->default_availability->value }}" @selected(old('machine_type_id', $machine->machine_type_id) == $type->id)>{{ $type->label() }}{{ $type->isActive() ? '' : ' (inactive)' }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </x-form-field>
        <x-masters.capacity-fields :record="$machine" />
        <x-masters.availability-field label="Availability" name="availability" :value="$machine->availability" :$availabilities />
        <x-form-field label="Specifications (optional)" name="specifications" class="col-span-full">
            <textarea class="field" id="specifications" name="specifications" rows="3" maxlength="2000" @error('specifications') aria-invalid="true" @enderror>{{ old('specifications', $machine->specifications) }}</textarea>
        </x-form-field>
    </x-masters.form>
</x-layouts.app>
