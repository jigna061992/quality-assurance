@use('App\Support\Decimal')
@php($unit = $batch->item->unit)
@php($today = today()->toDateString())
<x-layouts.app :title="'Batch '.$batch->batch_number">
    <x-page-header :subtitle="$batch->item->label()">
        <a href="{{ route('stock.show', $batch->item) }}" class="btn">Stock of this material</a>
    </x-page-header>

    <x-panel title="Batch details">
        <x-slot:actions><x-status-badge :status="$batch->currentStatus()" /></x-slot:actions>
        <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-3 xl:grid-cols-5">
            <div><dt class="text-muted">Received quantity</dt><dd class="pt-1">{{ Decimal::trim($batch->received_quantity) }} {{ $unit }}</dd></div>
            <div><dt class="text-muted">In store</dt><dd class="pt-1 font-semibold">{{ Decimal::trim($batch->available_quantity) }} {{ $unit }}</dd></div>
            <div><dt class="text-muted">Issued</dt><dd class="pt-1">{{ Decimal::trim($issuedQuantity) }} {{ $unit }}</dd></div>
            <div><dt class="text-muted">Received date</dt><dd class="pt-1">{{ $batch->received_date->format('d M Y') }}</dd></div>
            <div><dt class="text-muted">Expiry date</dt><dd class="pt-1"><x-expiry-date :$batch /></dd></div>
            <div><dt class="text-muted">Supplier</dt><dd class="pt-1">{{ $batch->supplier_name ?? '–' }}</dd></div>
            <div><dt class="text-muted">Purchase reference</dt><dd class="pt-1">{{ $batch->purchase_reference ?? '–' }}</dd></div>
            <div><dt class="text-muted">Material request</dt><dd class="pt-1">@if ($batch->materialRequest)<a href="{{ route('material-requests.show', $batch->materialRequest) }}" class="font-medium text-accent hover:underline">{{ $batch->materialRequest->number() }}</a>@else – @endif</dd></div>
            <div><dt class="text-muted">Created by</dt><dd class="pt-1">{{ $batch->creator?->name ?? 'System' }}</dd></div>
        </dl>
    </x-panel>

    @if ($allowedStatuses !== [] || auth()->user()->can('stock.manage'))
        <div class="grid items-start gap-6 lg:grid-cols-2 xl:grid-cols-3">
            @if ($allowedStatuses !== [])
                <x-panel title="Quality status">
                    <form method="POST" action="{{ route('stock.batches.status', $batch) }}" class="flex flex-col gap-4 p-4">
                        @csrf
                        @method('PATCH')
                        <x-submission-key bag="quality" />
                        <x-stock-field label="New status" name="quality_status" form="quality">
                            <select class="field" id="quality-quality_status" name="quality_status" required>
                                @foreach ($allowedStatuses as $status)
                                    <option value="{{ $status->value }}" @selected($errors->quality->any() && old('quality_status') === $status->value)>{{ $status->label() }}</option>
                                @endforeach
                            </select>
                        </x-stock-field>
                        <x-stock-field label="Notes (optional)" name="notes" form="quality">
                            <textarea class="field" id="quality-notes" name="notes" rows="2" maxlength="1000">{{ $errors->quality->any() ? old('notes') : '' }}</textarea>
                        </x-stock-field>
                        <button class="btn">Change status</button>
                    </form>
                </x-panel>
            @endif
            @can('stock.manage')
                <x-panel title="Return from production">
                    @if (bccomp($returnableQuantity, '0', 6) > 0)
                        <form method="POST" action="{{ route('stock.batches.return', $batch) }}" class="flex flex-col gap-4 p-4">
                            @csrf
                            <x-submission-key bag="return" />
                            <x-stock-field :label="'Quantity ('.$unit.')'" name="quantity" form="return">
                                <input class="field" id="return-quantity" name="quantity" inputmode="decimal" autocomplete="off" required value="{{ $errors->return->any() ? old('quantity') : '' }}">
                            </x-stock-field>
                            <x-stock-field label="Reference" name="reference" form="return">
                                <input class="field" id="return-reference" name="reference" maxlength="100" required value="{{ $errors->return->any() ? old('reference') : '' }}">
                            </x-stock-field>
                            <x-stock-field label="Date" name="entry_date" form="return">
                                <input class="field" id="return-entry_date" type="date" name="entry_date" max="{{ $today }}" required value="{{ $errors->return->any() ? old('entry_date') : $today }}">
                            </x-stock-field>
                            <button class="btn">Record return</button>
                        </form>
                    @else
                        <p class="p-4 text-sm text-muted">@term('Nothing to return here. Material issued to a work order is returned on its Material Issue page.')</p>
                    @endif
                </x-panel>
                <x-panel title="Adjust after a count">
                    <form method="POST" action="{{ route('stock.batches.adjust', $batch) }}" class="flex flex-col gap-4 p-4" data-confirm="Record this adjustment? It cannot be edited afterwards.">
                        @csrf
                        <x-submission-key bag="adjustment" />
                        <x-stock-field label="Change" name="direction" form="adjustment">
                            <select class="field" id="adjustment-direction" name="direction" required>
                                @foreach (['decrease' => 'Decrease stock', 'increase' => 'Increase stock'] as $value => $label)
                                    <option value="{{ $value }}" @selected($errors->adjustment->any() && old('direction') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </x-stock-field>
                        <x-stock-field :label="'Quantity ('.$unit.')'" name="quantity" form="adjustment">
                            <input class="field" id="adjustment-quantity" name="quantity" inputmode="decimal" autocomplete="off" required value="{{ $errors->adjustment->any() ? old('quantity') : '' }}">
                        </x-stock-field>
                        <x-stock-field label="Reason" name="notes" form="adjustment">
                            <textarea class="field" id="adjustment-notes" name="notes" rows="2" maxlength="1000" required>{{ $errors->adjustment->any() ? old('notes') : '' }}</textarea>
                        </x-stock-field>
                        <x-stock-field label="Date" name="entry_date" form="adjustment">
                            <input class="field" id="adjustment-entry_date" type="date" name="entry_date" max="{{ $today }}" required value="{{ $errors->adjustment->any() ? old('entry_date') : $today }}">
                        </x-stock-field>
                        <button class="btn">Record adjustment</button>
                    </form>
                </x-panel>
            @endcan
        </div>
    @endif

    <x-panel title="Batch history">
        @include('stock.partials.entry-table', ['showMaterial' => false, 'showBatch' => false])
        @if ($entries->hasPages())
            <div class="border-t border-line p-4">{{ $entries->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
