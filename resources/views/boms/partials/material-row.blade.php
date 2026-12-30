@php($field = "materials.{$index}")
@php($input = "materials[{$index}]")
<div data-row class="grid gap-4 p-4 sm:grid-cols-2 xl:grid-cols-[3fr_1fr_1fr_1fr_2fr_auto]">
    @if ($row['id'] ?? null)
        <input type="hidden" name="{{ $input }}[id]" value="{{ $row['id'] }}">
    @endif
    <x-form-field label="Material" :name="$field.'.item_id'">
        <select class="field" id="{{ $field }}.item_id" name="{{ $input }}[item_id]" required data-material-select @error($field.'.item_id') aria-invalid="true" @enderror>
            <option value="">Select</option>
            @foreach ($materials as $material)
                <option value="{{ $material->id }}" data-unit="{{ $material->unit }}" @selected(($row['item_id'] ?? null) == $material->id)>{{ $material->label() }}{{ $material->isProduct() ? ' (subassembly)' : '' }}{{ $material->isActive() ? '' : ' (inactive)' }}</option>
            @endforeach
            @can('items.manage')
                <option value="new">+ Add New Material</option>
            @endcan
        </select>
    </x-form-field>
    <x-form-field label="Quantity" :name="$field.'.quantity'">
        <input class="field" id="{{ $field }}.quantity" name="{{ $input }}[quantity]" value="{{ $row['quantity'] ?? '' }}" inputmode="decimal" required @error($field.'.quantity') aria-invalid="true" @enderror>
    </x-form-field>
    <x-form-field label="Unit" :name="$field.'.unit'">
        <select class="field" id="{{ $field }}.unit" name="{{ $input }}[unit]" required data-unit-select @error($field.'.unit') aria-invalid="true" @enderror>
            @foreach ($units as $unit)
                <option @selected(($row['unit'] ?? null) === $unit)>{{ $unit }}</option>
            @endforeach
        </select>
    </x-form-field>
    <x-form-field label="Wastage %" :name="$field.'.wastage_percent'">
        <input class="field" id="{{ $field }}.wastage_percent" name="{{ $input }}[wastage_percent]" value="{{ $row['wastage_percent'] ?? '0' }}" inputmode="decimal" @error($field.'.wastage_percent') aria-invalid="true" @enderror>
    </x-form-field>
    <x-form-field label="Used in step" :name="$field.'.step_number'">
        <select class="field" id="{{ $field }}.step_number" name="{{ $input }}[step_number]" data-step-select @error($field.'.step_number') aria-invalid="true" @enderror>
            <option value="">Not assigned</option>
            @foreach ($stepRows as $step)
                @if ($step['step_number'] ?? null)
                    <option value="{{ $step['step_number'] }}" @selected(($row['step_number'] ?? null) == $step['step_number'])>{{ $step['step_number'] }}. </option>
                @endif
            @endforeach
        </select>
    </x-form-field>
    <div class="flex items-start xl:pt-6">
        <button type="button" class="btn px-2.5" data-remove-row>Remove</button>
    </div>
    @can('stock.view')
        @include('boms.partials.stock-panel')
    @endcan
</div>
