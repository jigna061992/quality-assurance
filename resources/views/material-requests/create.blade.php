@use('App\Support\Decimal')
<x-layouts.app title="Create Material Request">
    <x-page-header subtitle="The shortage is worked out from usable stock when you save." />

    <form method="POST" action="{{ route('material-requests.store') }}" class="flex max-w-4xl flex-col gap-6">
        @csrf
        <x-panel>
            <div class="grid gap-4 p-4 sm:grid-cols-2">
                <x-form-field label="Material" name="item_id">
                    <select class="field" id="item_id" name="item_id" required @error('item_id') aria-invalid="true" @enderror>
                        <option value="">Select</option>
                        @foreach ($materials as $material)
                            <option value="{{ $material->id }}" @selected(old('item_id', $selectedItemId) == $material->id)>{{ $material->label() }} ({{ Decimal::trim($material->stock_usable) }} {{ $material->unit }} usable)</option>
                        @endforeach
                    </select>
                </x-form-field>
                <x-form-field label="Required quantity" name="required_quantity" hint="In the unit of the material.">
                    <input class="field" id="required_quantity" name="required_quantity" value="{{ old('required_quantity') }}" inputmode="decimal" autocomplete="off" required @error('required_quantity') aria-invalid="true" @enderror>
                </x-form-field>
                <x-form-field label="Required date" name="required_date">
                    <input class="field" id="required_date" type="date" name="required_date" value="{{ old('required_date') }}" min="{{ today()->toDateString() }}" required @error('required_date') aria-invalid="true" @enderror>
                </x-form-field>
                <x-form-field label="Related BOM (optional)" name="bom_id">
                    <select class="field" id="bom_id" name="bom_id" @error('bom_id') aria-invalid="true" @enderror>
                        <option value="">None</option>
                        @foreach ($boms as $bom)
                            <option value="{{ $bom->id }}" @selected(old('bom_id') == $bom->id)>{{ $bom->number() }}</option>
                        @endforeach
                    </select>
                </x-form-field>
                <x-form-field label="Reason" name="reason" class="sm:col-span-2">
                    <textarea class="field" id="reason" name="reason" rows="2" maxlength="1000" required @error('reason') aria-invalid="true" @enderror>{{ old('reason') }}</textarea>
                </x-form-field>
            </div>
        </x-panel>
        <div class="flex justify-end gap-2">
            <a href="{{ route('material-requests.index') }}" class="btn">Cancel</a>
            <button class="btn" name="status" value="draft">Save as draft</button>
            <button class="btn btn-primary" name="status" value="pending">Submit request</button>
        </div>
    </form>
</x-layouts.app>
