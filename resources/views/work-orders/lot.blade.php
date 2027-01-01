@use('App\Support\Decimal')
<x-layouts.app :title="$lot->lot_number.' of '.$lot->workOrder->number()">
    <x-page-header subtitle="Traceability from the raw material batches to finished goods stock.">
        <a href="{{ route('work-orders.show', $lot->workOrder) }}" class="btn">@term('Work order')</a>
        @if (bccomp($lot->pendingQuantity(), '0', 6) > 0 && $lot->undecidedInspection === null)
            @can('quality.inspect')
                <a href="{{ route('quality.inspect', $lot) }}" class="btn btn-primary">Inspect</a>
            @endcan
        @endif
    </x-page-header>

    <x-panel title="Finished lot">
        <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-3 xl:grid-cols-5">
            <div><dt class="text-muted">Lot number</dt><dd class="pt-1 font-medium">{{ $lot->lot_number }}</dd></div>
            <div><dt class="text-muted">Product</dt><dd class="pt-1">{{ $lot->item->label() }}</dd></div>
            <div><dt class="text-muted">Produced</dt><dd class="pt-1 font-semibold">{{ Decimal::trim($lot->quantity) }} {{ $lot->workOrder->unit }}</dd></div>
            <div><dt class="text-muted">Production date</dt><dd class="pt-1">{{ $lot->production_date->format('d M Y') }}</dd></div>
            <div><dt class="text-muted">Quality accepted</dt><dd class="pt-1 font-semibold text-success">{{ Decimal::trim($lot->inspected('accepted_quantity')) }}</dd></div>
            <div><dt class="text-muted">Quality rework</dt><dd class="pt-1">{{ Decimal::trim($lot->inspected('rework_quantity')) }}</dd></div>
            <div><dt class="text-muted">Quality rejected</dt><dd class="pt-1 font-semibold text-danger">{{ Decimal::trim($lot->inspected('rejected_quantity')) }}</dd></div>
            <div><dt class="text-muted">Pending inspection</dt><dd class="pt-1">{{ Decimal::trim($lot->pendingQuantity()) }}</dd></div>
            <div><dt class="text-muted">Finished goods stock</dt><dd class="pt-1">
                @if ($stockBatch === null)
                    Not in stock yet
                @else
                    @can('stock.view')
                        <a href="{{ route('stock.batches.show', $stockBatch) }}" class="font-medium text-accent hover:underline">{{ $stockBatch->batch_number }}</a>:
                    @endcan
                    {{ Decimal::trim($stockBatch->available_quantity) }} {{ $lot->item->unit }}
                @endif
            </dd></div>
        </dl>
    </x-panel>

    <x-panel title="Raw material batches">
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead><tr><th scope="col">Batch</th><th scope="col">Material</th><th scope="col" class="numeric">Used in this lot</th><th scope="col">Supplier</th><th scope="col">@term('Issues to the work order')</th></tr></thead>
                <tbody>
                    @foreach ($materials as $batchId => $rows)
                        @php($batch = $rows->first()->batch)
                        <tr>
                            <td class="font-medium whitespace-nowrap">
                                @can('stock.view')
                                    <a href="{{ route('stock.batches.show', $batch) }}" class="text-accent hover:underline">{{ $batch->batch_number }}</a>
                                @else
                                    {{ $batch->batch_number }}
                                @endcan
                            </td>
                            <td>{{ $rows->first()->item->label() }}</td>
                            <td class="numeric font-medium">{{ Decimal::trim($rows->reduce(fn ($sum, $row) => bcadd($sum, $row->quantity, 6), '0')) }} {{ $rows->first()->item->unit }}</td>
                            <td>{{ $batch->supplier_name ?? '–' }}</td>
                            <td class="min-w-48">
                                @foreach ($issues->get($batchId, []) as $issue)
                                    <p>{{ $issue->entry_date->format('d M Y') }}: {{ $issue->type->label() }}, {{ Decimal::trim(ltrim($issue->quantity, '-')) }} {{ $rows->first()->item->unit }} by {{ $issue->creator?->name ?? 'System' }}</p>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-panel>

    <x-panel title="Production entries of this lot">
        @include('work-orders.partials.entry-rows', ['entries' => $lot->productionEntries, 'showStep' => true, 'canReverse' => false])
    </x-panel>

    <x-panel title="Final inspections">
        @include('quality.partials.inspection-table', ['inspections' => $lot->inspectionHistory->each(fn ($inspection) => $inspection->setRelation('lot', $lot)), 'showOrder' => false])
    </x-panel>
</x-layouts.app>
