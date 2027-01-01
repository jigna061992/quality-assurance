@use('App\Support\Decimal')
<x-layouts.app title="Material Stock">
    <x-page-header subtitle="Only accepted batches that have not expired count as available. Quantities are in the unit of the material.">
        @can('material_requests.create')
            <a href="{{ route('material-requests.create') }}" class="btn">Create Material Request</a>
        @endcan
        @can('stock.manage')
            <a href="{{ route('stock.outward') }}" class="btn">Stock Outward</a>
            <a href="{{ route('stock.receive') }}" class="btn btn-primary">Stock Inward</a>
        @endcan
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-3">
        <x-stat-card label="Total Materials" icon="layers" :href="route('stock.index')" :value="$counts['total']" />
        <x-stat-card label="Low Stock Materials" icon="package" :href="route('stock.index', ['level' => 'low'])" :value="$counts['low']" note="Below the minimum stock" />
        <x-stat-card label="Out of Stock Materials" icon="circle-x" :href="route('stock.index', ['level' => 'out'])" :value="$counts['out']" note="No usable stock" />
    </div>

    @if ($totals->isNotEmpty())
        <x-panel title="Total stock by unit">
            <div class="relative overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th scope="col">Unit</th><th scope="col" class="numeric">Total available stock</th><th scope="col" class="numeric">Total stock inward</th><th scope="col" class="numeric">Total stock outward</th></tr></thead>
                    <tbody>
                        @foreach ($totals as $total)
                            <tr>
                                <td>{{ $total->unit }}</td>
                                <td class="numeric font-semibold">{{ Decimal::trim((string) $total->available) }}</td>
                                <td class="numeric">{{ Decimal::trim((string) $total->inward) }}</td>
                                <td class="numeric">{{ Decimal::trim((string) $total->outward) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="border-t border-line px-4 py-3 text-xs text-muted">Outward is the issued quantity less returns. Adjustments are only in the available stock.</p>
        </x-panel>
    @endif

    <x-panel>
        <form method="GET" action="{{ route('stock.index') }}" class="grid gap-4 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_auto] xl:items-end">
            <x-form-field label="Search" name="search">
                <input class="field" id="search" type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="Material code or name">
            </x-form-field>
            <x-form-field label="Show" name="level">
                <select class="field" id="level" name="level">
                    <option value="">All materials</option>
                    <option value="low" @selected(request('level') === 'low')>Low stock</option>
                    <option value="out" @selected(request('level') === 'out')>Out of stock</option>
                </select>
            </x-form-field>
            <div class="flex gap-2">
                <button class="btn">Filter</button>
                @if (request()->hasAny(['search', 'low', 'level']))
                    <a href="{{ route('stock.index') }}" class="btn border-transparent">Clear</a>
                @endif
            </div>
        </form>

        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Material</th>
                        <th scope="col">Unit</th>
                        <th scope="col" class="numeric">Received</th>
                        <th scope="col" class="numeric">Available</th>
                        <th scope="col" class="numeric">Pending</th>
                        <th scope="col" class="numeric">Blocked</th>
                        <th scope="col" class="numeric">Expired</th>
                        <th scope="col" class="numeric">Issued</th>
                        <th scope="col" class="numeric">Batches</th>
                        <th scope="col">Stock status</th>
                        <th scope="col" class="actions"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td class="min-w-32"><span class="font-medium">{{ $item->name }}</span><p class="text-xs text-muted">{{ $item->code }}</p></td>
                            <td>{{ $item->unit }}</td>
                            <td class="numeric">{{ Decimal::trim($item->stock_received) }}</td>
                            <td class="numeric font-semibold">{{ Decimal::trim($item->stock_usable) }}</td>
                            <td class="numeric">{{ Decimal::trim($item->stock_pending) }}</td>
                            <td class="numeric">{{ Decimal::trim($item->stock_blocked) }}</td>
                            <td class="numeric">{{ Decimal::trim($item->stock_expired) }}</td>
                            <td class="numeric">{{ Decimal::trim($item->stock_issued) }}</td>
                            <td class="numeric">{{ $item->stock_batches }}</td>
                            <td><x-status-badge :status="$item->stockStatus()" /></td>
                            <td class="actions">
                                <div class="flex justify-end gap-x-4">
                                    <a href="{{ route('stock.show', $item) }}" class="font-medium hover:text-accent">View</a>
                                    @if ($item->isActive() && auth()->user()->can('stock.manage'))
                                        <a href="{{ route('stock.issue', $item) }}" class="font-medium hover:text-accent">Issue</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="11" class="py-10 text-center text-muted">No materials match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($items->hasPages())
            <div class="border-t border-line p-4">{{ $items->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
