@use('App\Support\Decimal')
@php
    // After a failed submit, show exactly what was submitted, including removed rows.
    $isResubmission = session()->hasOldInput('base_quantity');
    $materialRows = $isResubmission ? old('materials', []) : $bom->items->map(fn ($line) => [
        'id' => $line->id,
        'item_id' => $line->item_id,
        'quantity' => Decimal::trim($line->quantity),
        'unit' => $line->unit,
        'wastage_percent' => Decimal::trim($line->wastage_percent),
        'step_number' => $line->routingStep?->step_number,
    ])->all();
    $stepRows = $isResubmission ? old('routing_steps', []) : $bom->routingSteps->map(fn ($step) => [
        'id' => $step->id,
        'step_number' => $step->step_number,
        'process_id' => $step->process_id,
        'process_name' => $step->process_name,
        'machine_group_id' => $step->machine_group_id,
        'machine_type_id' => $step->machine_type_id,
        'machine_id' => $step->machine_id,
        'setup_minutes' => Decimal::trim($step->setup_minutes),
        'run_minutes_per_piece' => Decimal::trim($step->run_minutes_per_piece),
        'batch_minutes' => Decimal::trim($step->batch_minutes),
        'inspection_required' => $step->inspection_required,
        'operation_description' => $step->operation_description,
    ])->all();

    if (! $isResubmission && ! $bom->exists) {
        $materialRows = [[]];
    }
@endphp

<form method="POST" action="{{ $action }}" class="flex flex-col gap-6" data-bom-form data-stock-url="{{ route('api.bom-stock-check') }}">
    @csrf
    @if ($bom->exists)
        @method('PUT')
    @endif

    @if ($errors->any())
        <div role="alert" class="rounded-lg border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">
            The BOM was not saved. Correct the highlighted fields.
            @foreach (['materials', 'routing_steps'] as $key)
                @error($key) <p>{{ $message }}</p> @enderror
            @endforeach
            @foreach ($errors->get('*.*.id') as $messages)
                <p>{{ $messages[0] }}</p>
            @endforeach
        </div>
    @endif

    <x-panel title="Header">
        <div class="grid gap-4 p-4 sm:grid-cols-2 xl:grid-cols-6">
            @if ($bom->exists)
                <x-form-field label="Product" name="product" class="xl:col-span-3">
                    <input class="field" id="product" value="{{ $bom->product->label() }}" disabled>
                </x-form-field>
                <x-form-field label="Version" name="version">
                    <input class="field" id="version" value="{{ $bom->version }}" disabled>
                </x-form-field>
            @else
                <x-form-field label="Product" name="product_id" class="xl:col-span-3">
                    <select class="field" id="product_id" name="product_id" required data-product-select @error('product_id') aria-invalid="true" @enderror>
                        <option value="">Select a product</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" data-unit="{{ $product->unit }}" data-next-version="{{ $product->boms_max_version + 1 }}" @selected(old('product_id') == $product->id)>{{ $product->label() }}</option>
                        @endforeach
                    </select>
                </x-form-field>
                <x-form-field label="Version" name="version" hint="Leave empty for the next version.">
                    <input class="field" id="version" type="number" min="1" name="version" value="{{ old('version') }}" @error('version') aria-invalid="true" @enderror>
                </x-form-field>
            @endif
            <x-form-field label="Status" name="status" class="xl:col-span-2">
                <input class="field" id="status" value="Draft" disabled>
            </x-form-field>
            <x-form-field label="Base quantity" name="base_quantity" class="xl:col-span-2">
                <input class="field" id="base_quantity" name="base_quantity" inputmode="decimal" required value="{{ old('base_quantity', $bom->exists ? Decimal::trim($bom->base_quantity) : '1') }}" @error('base_quantity') aria-invalid="true" @enderror>
            </x-form-field>
            <x-form-field label="Unit" name="unit" class="xl:col-span-2">
                <select class="field" id="unit" name="unit" required @error('unit') aria-invalid="true" @enderror>
                    @foreach ($units as $unit)
                        <option @selected(old('unit', $bom->unit ?? 'piece') === $unit)>{{ $unit }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <x-form-field label="Effective date" name="effective_date" class="xl:col-span-2">
                <input class="field" id="effective_date" type="date" name="effective_date" required value="{{ old('effective_date', ($bom->effective_date ?? today())->format('Y-m-d')) }}" @error('effective_date') aria-invalid="true" @enderror>
            </x-form-field>
            <x-form-field label="Description" name="description" class="col-span-full">
                <textarea class="field" id="description" name="description" rows="2" maxlength="2000">{{ old('description', $bom->description) }}</textarea>
            </x-form-field>
        </div>
    </x-panel>

    @include('boms.partials.routing-section')

    <x-panel title="Material lines">
        <x-slot:actions><button type="button" class="btn" data-add-row="material">Add material</button></x-slot:actions>
        <p class="mx-4 mt-4 rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-sm font-medium text-success empty:hidden" role="status" data-material-saved></p>
        @can('stock.view')
            {{-- Without a name, so it is never saved: it only drives the stock check. --}}
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-line px-4 py-3 text-sm">
                <label for="planned-quantity" class="font-medium">Check stock for a planned quantity of</label>
                <input class="field w-32" id="planned-quantity" inputmode="decimal" autocomplete="off" data-planned-quantity>
                <span class="text-muted">Leave empty to use the base quantity. This is not saved, and a shortage never blocks the BOM.</span>
            </div>
        @endcan
        <div class="flex flex-col divide-y divide-line" data-rows="material">
            @foreach ($materialRows as $index => $row)
                @include('boms.partials.material-row')
            @endforeach
        </div>
        <template data-template="material">@include('boms.partials.material-row', ['index' => '__INDEX__', 'row' => []])</template>
    </x-panel>

    <div class="flex justify-end gap-2">
        <a href="{{ $cancelUrl }}" class="btn">Cancel</a>
        <button class="btn btn-primary">Save draft</button>
    </div>
</form>

<x-process-modal />
<x-material-modal />
<x-material-request-modal :bom-id="$bom->id" />
