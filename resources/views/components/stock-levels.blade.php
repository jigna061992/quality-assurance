@props(['item'])
@use('App\Support\Decimal')
{{-- $item needs withStockLevels(). --}}
<dl class="grid grid-cols-2 gap-px overflow-hidden rounded-b-xl bg-line sm:grid-cols-4">
    @foreach ([
        'Usable (accepted)' => $item->stock_usable,
        'Pending inspection' => $item->stock_pending,
        'Expired' => $item->stock_expired,
        'Blocked or rejected' => $item->stock_blocked,
        'Total in store' => $item->stock_on_hand,
        'Total received' => $item->stock_received,
        'Issued' => $item->stock_issued,
        'Minimum level' => $item->minimum_stock,
    ] as $label => $quantity)
        <div class="bg-surface px-4 py-3">
            <dt class="text-xs text-muted">{{ $label }}</dt>
            <dd class="text-lg font-semibold tabular-nums">{{ Decimal::trim($quantity) }} <span class="text-xs font-normal text-muted">{{ $item->unit }}</span></dd>
        </div>
    @endforeach
</dl>
