<div class="grid [&:not(:has(*))]:hidden grid-cols-1 gap-4 min-[22rem]:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
    @if ($bomCounts !== null)
        <x-stat-card label="Total BOMs" icon="network" :href="route('boms.index')" :value="array_sum($bomCounts)" :note="$bomCounts['draft'].' draft, '.$bomCounts['inactive'].' inactive'" />
        <x-stat-card label="Active BOMs" icon="circle-check" :href="route('boms.index', ['status' => 'active'])" :value="$bomCounts['active']" :note="$bomCounts['active'] === 0 ? 'Activate a draft to use it' : 'Ready for production'" />
    @endif
    @if ($itemCounts !== null)
        <x-stat-card label="Total Items" icon="boxes" :href="route('items.index')" :value="array_sum($itemCounts)" />
        <x-stat-card label="Raw Materials" icon="layers" :href="route('items.raw-materials')" :value="$itemCounts['material']" />
        <x-stat-card label="Finished Products" icon="package" :href="route('items.finished-products')" :value="$itemCounts['product']" />
    @endif
    @if ($workOrders !== null)
        <x-stat-card label="Total Work Orders" icon="clipboard-list" :href="route('work-orders.index')" :value="array_sum($workOrders) - $workOrders['late']" :note="$workOrders['late'].' late'" />
        <x-stat-card label="Work Orders In Progress" icon="activity" :href="route('work-orders.progress')" :value="$workOrders['in_progress']" />
    @endif
    @if ($quality !== null)
        <x-stat-card label="Pending Inspections" icon="clipboard-check" :href="route('quality.pending')" :value="$quality['pending']" />
        <x-stat-card label="Accepted Production Quantity" icon="shield-check" :href="route('quality.results')" :value="$quality['accepted']" />
        <x-stat-card label="Rejected Production Quantity" icon="circle-x" :href="route('quality.results')" :value="$quality['rejected']" />
    @endif
</div>
