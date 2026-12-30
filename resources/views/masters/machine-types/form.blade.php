<x-layouts.app :title="$machineType->exists ? 'Edit '.$machineType->label() : 'New machine type'">
    <x-page-header subtitle="A kind of machine. Register installed machines under Machines, and link processes under Processes." />
    <x-masters.form :record="$machineType" prefix="machine-types">
        <x-form-field label="Machine group" name="machine_group_id">
            <select class="field" id="machine_group_id" name="machine_group_id" required @error('machine_group_id') aria-invalid="true" @enderror>
                <option value="">Select</option>
                @foreach ($machineGroups as $group)
                    <option value="{{ $group->id }}" @selected(old('machine_group_id', $machineType->machine_group_id) == $group->id)>{{ $group->label() }}{{ $group->isActive() ? '' : ' (inactive)' }}</option>
                @endforeach
            </select>
        </x-form-field>
        <x-masters.availability-field label="Default availability of new machines" name="default_availability" :value="$machineType->default_availability" :$availabilities />
        <x-masters.capacity-fields :record="$machineType" />
    </x-masters.form>
</x-layouts.app>
