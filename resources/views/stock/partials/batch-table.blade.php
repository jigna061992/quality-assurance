@use('App\Support\Decimal')
{{-- $batches; $showMaterial adds the material column and needs the item relation. --}}
<div class="relative overflow-x-auto">
    <table class="data-table">
        <thead>
            <tr>
                <th scope="col">Batch</th>
                @if ($showMaterial)
                    <th scope="col">Material</th>
                @endif
                <th scope="col" class="numeric">Received</th>
                <th scope="col" class="numeric">In store</th>
                <th scope="col">Unit</th>
                <th scope="col">Received on</th>
                <th scope="col">Expiry</th>
                <th scope="col">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($batches as $batch)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('stock.batches.show', $batch) }}" class="font-medium text-accent hover:underline">{{ $batch->batch_number }}</a></td>
                    @if ($showMaterial)
                        <td class="min-w-32">{{ $batch->item->label() }}</td>
                    @endif
                    <td class="numeric">{{ Decimal::trim($batch->received_quantity) }}</td>
                    <td class="numeric font-semibold">{{ Decimal::trim($batch->available_quantity) }}</td>
                    <td>{{ $showMaterial ? $batch->item->unit : $item->unit }}</td>
                    <td class="whitespace-nowrap">{{ $batch->received_date->format('d M Y') }}</td>
                    <td><x-expiry-date :$batch /></td>
                    <td><x-status-badge :status="$batch->currentStatus()" /></td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-10 text-center text-muted">No batches found.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@if ($batches->hasPages())
    <div class="border-t border-line p-4">{{ $batches->links() }}</div>
@endif
