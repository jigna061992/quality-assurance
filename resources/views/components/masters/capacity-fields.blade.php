@props(['record'])
<x-form-field label="Capacity (optional)" name="capacity">
    <input class="field" id="capacity" name="capacity" inputmode="decimal" value="{{ old('capacity', $record->capacity === null ? '' : \App\Support\Decimal::trim($record->capacity)) }}" @error('capacity') aria-invalid="true" @enderror>
</x-form-field>
<x-form-field label="Capacity unit" name="capacity_unit" hint="For example kW, tonnes, mm or pieces/hour.">
    <input class="field" id="capacity_unit" name="capacity_unit" maxlength="50" value="{{ old('capacity_unit', $record->capacity_unit) }}" @error('capacity_unit') aria-invalid="true" @enderror>
</x-form-field>
