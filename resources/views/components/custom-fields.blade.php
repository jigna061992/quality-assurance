@props(['module', 'values' => null])
@use('App\Enums\CustomFieldType')
@inject('industry', 'App\Support\CurrentIndustry')
{{-- Extra inputs of the current industry. Nothing when it has none. --}}
@foreach ($industry->customFields($module) as $field)
    @php
        $key = "custom_values.{$field->field_name}";
        $id = "custom-{$field->field_name}";
        $value = old($key, $values[$field->field_name] ?? '');
    @endphp
    <x-form-field :label="$field->is_required ? $field->field_label : $field->field_label.' (optional)'" :name="$key" :for="$id" {{ $attributes }}>
        @if ($field->field_type === CustomFieldType::Select)
            <select class="field" id="{{ $id }}" name="custom_values[{{ $field->field_name }}]" @required($field->is_required) @error($key) aria-invalid="true" @enderror>
                <option value="">Select</option>
                @foreach ($field->options ?? [] as $option)
                    <option @selected($value === $option)>{{ $option }}</option>
                @endforeach
            </select>
        @else
            <input class="field" id="{{ $id }}" name="custom_values[{{ $field->field_name }}]" value="{{ $value }}" @required($field->is_required) @error($key) aria-invalid="true" @enderror
                @if ($field->field_type === CustomFieldType::Date) type="date" @elseif ($field->field_type === CustomFieldType::Number) inputmode="decimal" autocomplete="off" @else maxlength="255" @endif>
        @endif
    </x-form-field>
@endforeach
