@props(['label', 'name', 'value', 'availabilities'])
<x-form-field :label="$label" :name="$name">
    <select class="field" id="{{ $name }}" name="{{ $name }}">
        @foreach ($availabilities as $availability)
            <option value="{{ $availability->value }}" @selected(old($name, $value?->value ?? 'available') === $availability->value)>{{ $availability->label() }}</option>
        @endforeach
    </select>
</x-form-field>
