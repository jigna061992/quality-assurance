@use('App\Enums\RecordStatus')
<x-layouts.app :title="$shift->exists ? 'Edit '.$shift->name : 'New shift'">
    <x-page-header subtitle="Several shifts may be active on the same day." />
    <form method="POST" action="{{ $shift->exists ? route('planning.shifts.update', $shift) : route('planning.shifts.store') }}" class="flex max-w-4xl flex-col gap-6">
        @csrf
        @if ($shift->exists)
            @method('PUT')
        @endif
        <x-panel>
            <div class="grid gap-4 p-4 sm:grid-cols-2">
                <x-form-field label="Shift name" name="name">
                    <input class="field" id="name" name="name" value="{{ old('name', $shift->name) }}" maxlength="255" required>
                </x-form-field>
                <x-form-field label="Status" name="status">
                    <select class="field" id="status" name="status">
                        @foreach (RecordStatus::cases() as $status)
                            <option value="{{ $status->value }}" @selected(old('status', $shift->status->value) === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </x-form-field>
                @foreach (['start_time' => 'Start time', 'end_time' => 'End time', 'break_start' => 'Break start (optional)', 'break_end' => 'Break end (optional)'] as $field => $label)
                    <x-form-field :$label :name="$field" :hint="$field === 'end_time' ? 'Earlier than the start: the shift ends on the next day.' : null">
                        <input class="field" id="{{ $field }}" type="time" name="{{ $field }}" value="{{ old($field, substr((string) $shift->{$field}, 0, 5)) }}" @required(in_array($field, ['start_time', 'end_time'], true))>
                    </x-form-field>
                @endforeach
                <fieldset class="sm:col-span-2">
                    <legend class="text-sm font-medium">Working days</legend>
                    <div class="flex flex-wrap gap-x-6 gap-y-3 pt-2">
                        @foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $index => $day)
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="size-4 accent-accent" name="working_days[]" value="{{ $index + 1 }}" @checked(in_array($index + 1, old('working_days', $errors->any() ? [] : $shift->working_days)))> {{ $day }}</label>
                        @endforeach
                    </div>
                    @error('working_days')<p class="pt-1 text-xs text-danger">{{ $message }}</p>@enderror
                </fieldset>
            </div>
        </x-panel>
        <div class="flex justify-end gap-2">
            <a href="{{ route('planning.calendar') }}" class="btn">Cancel</a>
            <button class="btn btn-primary">Save shift</button>
        </div>
    </form>
</x-layouts.app>
