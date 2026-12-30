<x-layouts.app :title="$defect->exists ? 'Edit '.$defect->label() : 'New defect'">
    <x-masters.form :record="$defect" prefix="quality.defects">
        <x-form-field label="Related process" name="process_id" hint="Leave on General when no single process causes it.">
            <select class="field" id="process_id" name="process_id">
                <option value="">General</option>
                @foreach ($processes as $process)
                    <option value="{{ $process->id }}" @selected(old('process_id', $defect->process_id) == $process->id)>{{ $process->label() }}{{ $process->isActive() ? '' : ' (inactive)' }}</option>
                @endforeach
            </select>
        </x-form-field>
    </x-masters.form>
</x-layouts.app>
