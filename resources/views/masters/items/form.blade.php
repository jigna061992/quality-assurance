@use('App\Support\Decimal')
<x-layouts.app :title="$item->exists ? 'Edit '.$item->label() : 'Add Item'">
    <x-page-header subtitle="Saving an item does not change stock. Stock is added on the Stock Inward page." />
    <x-masters.form :record="$item" prefix="items">
        <x-form-field label="Item type" name="type">
            <select class="field" id="type" name="type" required @error('type') aria-invalid="true" @enderror>
                @foreach ($types as $type)
                    <option value="{{ $type->value }}" @selected(old('type', $item->type?->value) === $type->value)>{{ $type->label() }}</option>
                @endforeach
            </select>
        </x-form-field>
        <x-form-field label="Category (optional)" name="category">
            <input class="field" id="category" name="category" list="categories" value="{{ old('category', $item->category) }}" maxlength="100" autocomplete="off" @error('category') aria-invalid="true" @enderror>
            <datalist id="categories">
                @foreach ($categories as $category)
                    <option value="{{ $category }}"></option>
                @endforeach
            </datalist>
        </x-form-field>
        <x-form-field label="Unit of measurement" name="unit">
            <select class="field" id="unit" name="unit" required @error('unit') aria-invalid="true" @enderror>
                <option value="">Select</option>
                @foreach ($units as $unit)
                    <option @selected(old('unit', $item->unit) === $unit)>{{ $unit }}</option>
                @endforeach
            </select>
        </x-form-field>
        <x-form-field label="Minimum stock level" name="minimum_stock" hint="In the unit of the item. Below this level the stock is shown as low.">
            <input class="field" id="minimum_stock" name="minimum_stock" inputmode="decimal" value="{{ old('minimum_stock', Decimal::trim($item->minimum_stock)) }}" @error('minimum_stock') aria-invalid="true" @enderror>
        </x-form-field>
        <x-form-field label="Expiry tracking" name="tracks_expiry" :hint="$requiresExpiry ? 'Every raw material of this industry tracks expiry. Products follow this setting.' : 'If required, every batch needs an expiry date.'">
            <select class="field" id="tracks_expiry" name="tracks_expiry" @error('tracks_expiry') aria-invalid="true" @enderror>
                @foreach (['0' => 'Not required', '1' => 'Required'] as $value => $label)
                    <option value="{{ $value }}" @selected((string) (int) old('tracks_expiry', $item->exists ? $item->tracks_expiry : $requiresExpiry) === (string) $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-form-field>
        <fieldset class="col-span-full grid gap-4 border-t border-line pt-4 sm:grid-cols-2">
            <legend class="float-left mb-2 w-full font-semibold sm:col-span-2">Material details (optional)</legend>
            <x-form-field label="Material type" name="material_type" hint="For example Sheet, Rod or Powder.">
                <input class="field" id="material_type" name="material_type" value="{{ old('material_type', $item->material_type) }}" maxlength="100" @error('material_type') aria-invalid="true" @enderror>
            </x-form-field>
            <x-form-field label="Grade" name="grade">
                <input class="field" id="grade" name="grade" value="{{ old('grade', $item->grade) }}" maxlength="100" @error('grade') aria-invalid="true" @enderror>
            </x-form-field>
            @foreach (['thickness' => 'Thickness', 'width' => 'Width', 'length' => 'Length'] as $name => $label)
                <x-form-field :$label :$name>
                    <input class="field" id="{{ $name }}" name="{{ $name }}" inputmode="decimal" autocomplete="off" value="{{ old($name, $item->$name === null ? '' : Decimal::trim($item->$name)) }}" @error($name) aria-invalid="true" @enderror>
                </x-form-field>
            @endforeach
            <x-form-field label="Unit of the dimensions" name="dimension_unit">
                <select class="field" id="dimension_unit" name="dimension_unit" @error('dimension_unit') aria-invalid="true" @enderror>
                    @foreach (\App\Http\Requests\Masters\StoreItemRequest::DIMENSION_UNITS as $unit)
                        <option @selected(old('dimension_unit', $item->dimension_unit ?? 'mm') === $unit)>{{ $unit }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <x-form-field label="Other dimensions" name="other_dimensions" hint="For example diameter or density." class="sm:col-span-2">
                <input class="field" id="other_dimensions" name="other_dimensions" value="{{ old('other_dimensions', $item->other_dimensions) }}" maxlength="255" @error('other_dimensions') aria-invalid="true" @enderror>
            </x-form-field>
            <x-form-field label="Specification" name="specification" class="sm:col-span-2">
                <textarea class="field" id="specification" name="specification" rows="2" maxlength="2000" @error('specification') aria-invalid="true" @enderror>{{ old('specification', $item->specification) }}</textarea>
            </x-form-field>
        </fieldset>
    </x-masters.form>
</x-layouts.app>
