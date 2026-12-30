{{-- Stock of the material in this line; filled by resources/js/bom-stock.js. It never blocks saving. --}}
<div class="flex flex-col gap-3 rounded-lg border border-line bg-canvas/60 p-3 text-sm sm:col-span-2 xl:col-span-6" data-stock-panel aria-live="polite" hidden>
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
        <span class="font-medium">Stock</span>
        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium before:size-1.5 before:rounded-full before:bg-current" data-stock-status></span>
        <p class="font-medium text-danger empty:hidden" data-stock-message></p>
        @can('material_requests.create')
            <button type="button" class="cursor-pointer font-medium text-accent hover:underline" data-request-material hidden>Create Material Request</button>
        @endcan
    </div>
    <dl class="grid grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-4 xl:grid-cols-8">
        @foreach (['required' => 'Required', 'usable' => 'Accepted, usable', 'shortage' => 'Shortage', 'on_hand' => 'Total in store', 'pending' => 'Pending inspection', 'expired' => 'Expired', 'blocked' => 'Blocked or rejected', 'minimum' => 'Minimum level'] as $key => $label)
            <div><dt class="text-xs text-muted">{{ $label }}</dt><dd class="font-medium tabular-nums" data-stock="{{ $key }}"></dd></div>
        @endforeach
    </dl>
</div>
