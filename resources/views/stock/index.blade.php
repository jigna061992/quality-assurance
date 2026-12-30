@use('App\Support\Decimal')
<x-layouts.app title="Material Stock">
    <x-page-header subtitle="Only accepted batches that have not expired count as available. Quantities are in the unit of the material.">
        @can('material_requests.create')
            <a href="{{ route('material-requests.create') }}" class="btn">Create Material Request</a>
        @endcan
        @can('stock.manage')
            <a href="{{ route('stock.receive') }}" class="btn btn-primary">Receive Stock</a>
        @endcan
    </x-page-header>

    <x-panel>
        <form method="GET" action="{{ route('stock.index') }}" class="grid gap-4 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_auto] xl:items-end">
            <x-form-field label="Search" name="search">
                <input class="field" id="search" type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="Material code or name">
            </x-form-field>
            <x-form-field label="Show" name="low">
                <select class="field" id="low" name="low">
                    <option value="">All materials</option>
                    <option value="1" @selected(request('low') === '1')>Low or no usable stock</option>
                </select>
            </x-form-field>
            <div class="flex gap-2">
                <button class="btn">Filter</button>
                @if (request()->hasAny(['search', 'low']))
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
                                    @can('stock.manage')
                                        <a href="{{ route('stock.issue', $item) }}" class="font-medium hover:text-accent">Issue</a>
                                    @endcan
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
