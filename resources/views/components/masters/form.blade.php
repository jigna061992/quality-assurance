@props(['record', 'prefix'])
{{-- Form frame with the fields every master record has; the slot adds the specific ones. --}}
<form method="POST" action="{{ $record->exists ? route($prefix.'.update', $record) : route($prefix.'.store') }}" class="flex max-w-4xl flex-col gap-6">
    @csrf
    @if ($record->exists)
        @method('PUT')
    @endif
    <x-panel>
        <div class="grid gap-4 p-4 sm:grid-cols-2">
            <x-form-field label="Code" name="code">
                <input class="field" id="code" name="code" value="{{ old('code', $record->code) }}" maxlength="50" required @error('code') aria-invalid="true" @enderror>
            </x-form-field>
            <x-form-field label="Name" name="name">
                <input class="field" id="name" name="name" value="{{ old('name', $record->name) }}" maxlength="255" required @error('name') aria-invalid="true" @enderror>
            </x-form-field>
            <x-form-field label="Description" name="description" class="col-span-full">
                <textarea class="field" id="description" name="description" rows="2" maxlength="2000" @error('description') aria-invalid="true" @enderror>{{ old('description', $record->description) }}</textarea>
            </x-form-field>
            {{ $slot }}
            <x-form-field label="Status" name="status">
                <select class="field" id="status" name="status">
                    @foreach (\App\Enums\RecordStatus::cases() as $status)
                        <option value="{{ $status->value }}" @selected(old('status', $record->status?->value ?? 'active') === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </x-form-field>
        </div>
    </x-panel>
    {{ $extra ?? '' }}
    <div class="flex justify-end gap-2">
        <a href="{{ route($prefix.'.index') }}" class="btn">Cancel</a>
        <button class="btn btn-primary">Save</button>
    </div>
</form>
