@use('App\Support\Decimal')
@if ($line)
    <td class="min-w-32">{{ $line->item->label() }}</td>
    <td class="numeric">
        {{ Decimal::trim($line->quantity) }}
        @if (bccomp($line->wastage_percent, '0', 4) > 0)
            <p class="text-xs text-muted">plus {{ Decimal::trim($line->wastage_percent) }}% wastage</p>
        @endif
    </td>
    <td>{{ $line->unit }}</td>
    <td class="numeric">@can('stock.view'){{ Decimal::trim($line->item->stock_usable) }} {{ $line->item->unit }}@else – @endcan</td>
@else
    <td colspan="4" class="text-muted">No materials</td>
@endif
