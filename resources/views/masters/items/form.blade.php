@use('App\Support\Decimal')
<x-layouts.app :title="$item->exists ? 'Edit '.$item->label() : 'Add Item'">
    <x-page-header subtitle="Saving an item does not change stock. Stock is added on the Receive Stock page." />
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
        <x-form-field label="Expiry tracking" name="tracks_expiry" hint="If required, every batch needs an expiry date.">
            <select class="field" id="tracks_expiry" name="tracks_expiry" @error('tracks_expiry') aria-invalid="true" @enderror>
                @foreach (['0' => 'Not required', '1' => 'Required'] as $value => $label)
                    <option value="{{ $value }}" @selected((string) (int) old('tracks_expiry', $item->tracks_expiry) === (string) $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-form-field>
    </x-masters.form>
</x-layouts.app>
