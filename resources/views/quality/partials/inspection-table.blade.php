@use('App\Support\Decimal')
<div class="relative overflow-x-auto">
    <table class="data-table">
        <thead><tr><th scope="col">Inspection</th>@if ($showOrder)<th scope="col">@term('Work order')</th>@endif<th scope="col">Lot</th><th scope="col" class="numeric">Inspected</th><th scope="col" class="numeric">Accepted</th><th scope="col" class="numeric">Rework</th><th scope="col" class="numeric">Rejected</th><th scope="col">Defects and notes</th><th scope="col">Inspector</th></tr></thead>
        <tbody>
            @forelse ($inspections as $inspection)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('quality.inspections.show', $inspection) }}" class="font-medium text-accent hover:underline">{{ $inspection->number() }}</a><p class="pb-1 text-xs text-muted">{{ ($inspection->inspected_at ?? $inspection->created_at)->format('d M Y H:i') }}</p><x-status-badge :status="$inspection->status" /></td>
                    @if ($showOrder)
                        <td class="min-w-32"><a href="{{ route('work-orders.show', $inspection->workOrder) }}" class="font-medium text-accent hover:underline">{{ $inspection->workOrder->number() }}</a><p class="text-xs text-muted">{{ $inspection->workOrder->product->name }}</p></td>
                    @endif
                    <td><a href="{{ route('work-orders.lots.show', $inspection->finished_lot_id) }}" class="font-medium text-accent hover:underline">{{ $inspection->lot->lot_number }}</a></td>
                    @foreach (['inspected_quantity', 'accepted_quantity', 'rework_quantity', 'rejected_quantity'] as $column)
                        <td class="numeric">{{ Decimal::trim($inspection->{$column}) }}</td>
                    @endforeach
                    <td class="min-w-48">
                        @foreach ($inspection->defects as $row)
                            <p>{{ Decimal::trim($row->quantity) }} × {{ $row->defect->name }}: <span class="text-muted">{{ $row->reason }}</span></p>
                        @endforeach
                        @if ($inspection->reworkStep)
                            <p>Rework to {{ $inspection->reworkStep->process_name }}</p>
                        @endif
                        <p class="text-xs whitespace-pre-line text-muted">{{ $inspection->notes }}</p>
                    </td>
                    <td>{{ $inspection->inspector?->name ?? 'System' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="py-10 text-center text-muted">No inspections recorded yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
