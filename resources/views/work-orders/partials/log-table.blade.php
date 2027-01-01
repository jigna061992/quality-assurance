<div class="relative overflow-x-auto">
    <table class="data-table">
        <thead><tr><th scope="col">Date</th>@if ($showOrder)<th scope="col">@term('Work order')</th>@endif<th scope="col">From</th><th scope="col">To</th><th scope="col">Reason</th><th scope="col">User</th></tr></thead>
        <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td class="whitespace-nowrap">{{ $log->created_at->format('d M Y H:i') }}</td>
                    @if ($showOrder)
                        <td class="min-w-32"><a href="{{ route('work-orders.show', $log->workOrder) }}" class="font-medium text-accent hover:underline">{{ $log->workOrder->number() }}</a><p class="text-xs text-muted">{{ $log->workOrder->product->name }}</p></td>
                    @endif
                    <td>@if ($log->from_status)<x-status-badge :status="$log->from_status" />@else – @endif</td>
                    <td><x-status-badge :status="$log->to_status" /></td>
                    <td class="min-w-48 whitespace-pre-line">{{ $log->reason ?? '–' }}</td>
                    <td>{{ $log->user?->name ?? 'System' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-10 text-center text-muted">No history found.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
