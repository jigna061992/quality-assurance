@props(['module', 'values' => null])
@use('App\Enums\CustomFieldType')
@inject('industry', 'App\Support\CurrentIndustry')
{{-- Entries of a description list, for the custom fields that have a value. --}}
@foreach ($industry->customFields($module) as $field)
    @if (filled($values[$field->field_name] ?? null))
        <div><dt class="text-muted">{{ $field->field_label }}</dt><dd class="pt-1 break-words">{{ $field->field_type === CustomFieldType::Date ? \Illuminate\Support\Carbon::parse($values[$field->field_name])->format('d M Y') : $values[$field->field_name] }}</dd></div>
    @endif
@endforeach
