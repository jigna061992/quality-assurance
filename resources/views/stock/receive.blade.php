@use('App\Support\Decimal')
<x-layouts.app title="Stock Inward">
    <x-page-header subtitle="Records a delivery as a new batch. It can be used once quality control accepts it." />

    <form method="POST" action="{{ route('stock.receive.store') }}" class="flex max-w-4xl flex-col gap-6" data-receipt-form>
        @csrf
        <x-submission-key />
        <x-panel>
            <div class="grid gap-4 p-4 sm:grid-cols-2">
                <x-form-field label="Material" name="item_id">
                    <select class="field" id="item_id" name="item_id" required @error('item_id') aria-invalid="true" @enderror>
                        <option value="">Select</option>
                        @foreach ($materials as $material)
                            <option value="{{ $material->id }}" data-unit="{{ $material->unit }}" @if ($material->tracks_expiry) data-tracks-expiry @endif @selected(old('item_id', $selectedItemId) == $material->id)>{{ $material->label() }}</option>
                        @endforeach
                    </select>
                </x-form-field>
                <x-form-field label="Material request (optional)" name="material_request_id" hint="Only approved requests. The receipt updates the request.">
                    <select class="field" id="material_request_id" name="material_request_id" @error('material_request_id') aria-invalid="true" @enderror>
                        <option value="">None</option>
                        @foreach ($materialRequests as $materialRequest)
                            <option value="{{ $materialRequest->id }}" data-item="{{ $materialRequest->item_id }}" @selected(old('material_request_id', $selectedRequest?->id) == $materialRequest->id)>{{ $materialRequest->number() }}: {{ $materialRequest->item->code }}, {{ Decimal::trim($materialRequest->quantityToReceive()) }} {{ $materialRequest->item->unit }}</option>
                        @endforeach
                    </select>
                </x-form-field>
                <x-form-field label="Batch/lot number" name="batch_number">
                    <input class="field" id="batch_number" name="batch_number" value="{{ old('batch_number') }}" maxlength="100" autocomplete="off" required @error('batch_number') aria-invalid="true" @enderror>
                </x-form-field>
                <x-form-field label="Received quantity" name="received_quantity">
                    <div class="flex items-center gap-2">
                        <input class="field" id="received_quantity" name="received_quantity" value="{{ old('received_quantity') }}" inputmode="decimal" autocomplete="off" required @error('received_quantity') aria-invalid="true" @enderror>
                        <span class="w-12 text-sm text-muted" data-unit-label></span>
                    </div>
                </x-form-field>
                <x-form-field label="Received date" name="received_date">
                    <input class="field" id="received_date" type="date" name="received_date" value="{{ old('received_date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required @error('received_date') aria-invalid="true" @enderror>
                </x-form-field>
                <x-form-field label="Expiry date" name="expiry_date">
                    <input class="field" id="expiry_date" type="date" name="expiry_date" value="{{ old('expiry_date') }}" @error('expiry_date') aria-invalid="true" @enderror>
                    <p class="text-xs text-muted" data-expiry-hint>Required only if the material tracks expiry.</p>
                </x-form-field>
                <x-form-field label="Supplier name (optional)" name="supplier_name">
                    <input class="field" id="supplier_name" name="supplier_name" value="{{ old('supplier_name') }}" maxlength="255" @error('supplier_name') aria-invalid="true" @enderror>
                </x-form-field>
                <x-form-field label="Purchase reference number (optional)" name="purchase_reference">
                    <input class="field" id="purchase_reference" name="purchase_reference" value="{{ old('purchase_reference') }}" maxlength="100" @error('purchase_reference') aria-invalid="true" @enderror>
                </x-form-field>
                <x-form-field label="Quality status" name="quality_status">
                    <select class="field" id="quality_status" name="quality_status" required @error('quality_status') aria-invalid="true" @enderror>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}" @selected(old('quality_status') === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </x-form-field>
                <x-form-field label="Remarks (optional)" name="notes" class="sm:col-span-2">
                    <textarea class="field" id="notes" name="notes" rows="2" maxlength="1000" @error('notes') aria-invalid="true" @enderror>{{ old('notes') }}</textarea>
                </x-form-field>
            </div>
        </x-panel>
        <div class="flex justify-end gap-2">
            <a href="{{ route('stock.index') }}" class="btn">Cancel</a>
            <button class="btn btn-primary">Receive Stock</button>
        </div>
    </form>
</x-layouts.app>
