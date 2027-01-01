@use('App\Support\Decimal')
{{-- $entries; $showMaterial adds material and batch and needs those relations. --}}
<div class="relative overflow-x-auto">
    <table class="data-table">
        <thead>
            <tr>
                <th scope="col">Date</th>
                <th scope="col">Transaction</th>
                @if ($showMaterial)
                    <th scope="col">Material</th>
                @endif
                @if ($showBatch)
                    <th scope="col">Batch</th>
                @endif
                <th scope="col" class="numeric">Previous</th>
                <th scope="col" class="numeric">Quantity</th>
                <th scope="col" class="numeric">Updated balance</th>
                <th scope="col">Reference</th>
                <th scope="col">Recorded by</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($entries as $entry)
                <tr>
                    <td class="whitespace-nowrap">{{ $entry->entry_date->format('d M Y') }}</td>
                    <td class="min-w-40">{{ $entry->type->label() }}@if ($entry->requested_quantity)<p class="text-xs text-muted">Requested {{ Decimal::trim($entry->requested_quantity) }}</p>@endif @if ($entry->notes)<p class="max-w-prose text-xs whitespace-pre-line text-muted">{{ $entry->notes }}</p>@endif</td>
                    @if ($showMaterial)
                        <td class="min-w-32">{{ $entry->item->label() }}</td>
                    @endif
                    @if ($showBatch)
                        <td class="whitespace-nowrap"><a href="{{ route('stock.batches.show', $entry->batch) }}" class="font-medium text-accent hover:underline">{{ $entry->batch->batch_number }}</a></td>
                    @endif
                    <td class="numeric">{{ Decimal::trim($entry->previousBalance()) }}</td>
                    <td class="numeric font-medium">{{ $entry->type === \App\Enums\StockEntryType::StatusChanged ? '–' : (bccomp($entry->quantity, '0', 6) > 0 ? '+' : '').Decimal::trim($entry->quantity) }}</td>
                    <td class="numeric">{{ Decimal::trim($entry->balance_after) }}</td>
                    <td>{{ $entry->reference ?? '–' }}</td>
                    <td>{{ $entry->creator?->name ?? 'System' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="py-10 text-center text-muted">No transactions found.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
