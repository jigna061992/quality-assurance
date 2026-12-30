<div class="grid items-start gap-4 p-4 sm:grid-cols-3 xl:grid-cols-[3fr_2fr_1fr_1fr_1fr_1fr_auto]" data-line>
    <x-form-field label="Parameter" :name="'items.'.$index.'.parameter'" :for="'parameter-'.$index">
        <input class="field" id="parameter-{{ $index }}" name="items[{{ $index }}][parameter]" value="{{ $line['parameter'] ?? '' }}" maxlength="255" required>
    </x-form-field>
    <x-form-field label="Type" :name="'items.'.$index.'.type'" :for="'type-'.$index">
        <select class="field" id="type-{{ $index }}" name="items[{{ $index }}][type]" data-type>
            @foreach ($types as $type)
                <option value="{{ $type->value }}" @selected(($line['type'] ?? null) === $type->value)>{{ $type->label() }}</option>
            @endforeach
        </select>
    </x-form-field>
    @foreach (['unit' => ['Unit', 'text', 20], 'minimum' => ['Minimum', 'decimal', 17], 'maximum' => ['Maximum', 'decimal', 17]] as $field => [$label, $mode, $length])
        <x-form-field :$label :name="'items.'.$index.'.'.$field" :for="$field.'-'.$index">
            <input class="field" id="{{ $field }}-{{ $index }}" name="items[{{ $index }}][{{ $field }}]" value="{{ $line[$field] ?? '' }}" inputmode="{{ $mode }}" maxlength="{{ $length }}" autocomplete="off" data-measured-only>
        </x-form-field>
    @endforeach
    <x-form-field label="Samples" :name="'items.'.$index.'.sample_size'" :for="'sample-size-'.$index">
        <input class="field" id="sample-size-{{ $index }}" name="items[{{ $index }}][sample_size]" value="{{ $line['sample_size'] ?? 1 }}" type="number" min="1" max="50" required>
    </x-form-field>
    <button type="button" class="btn border-transparent text-danger sm:self-end" data-remove-line>Remove</button>
</div>
