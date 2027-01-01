<x-layouts.app :title="'Stock of '.$item->label()">
    <x-page-header :subtitle="$item->tracks_expiry ? 'Tracks expiry: every batch has an expiry date.' : null">
        <a href="{{ route('stock.index') }}" class="btn">Back to stock</a>
        @can('material_requests.create')
            <a href="{{ route('material-requests.create', ['item_id' => $item->id]) }}" class="btn">Create Material Request</a>
        @endcan
        @if ($item->isActive() && auth()->user()->can('stock.manage'))
            <a href="{{ route('stock.issue', $item) }}" class="btn">Issue</a>
            <a href="{{ route('stock.receive', ['item_id' => $item->id]) }}" class="btn btn-primary">Receive Stock</a>
        @endif
    </x-page-header>

    <x-panel title="Stock levels">
        <x-slot:actions><x-status-badge :status="$item->stockStatus()" /></x-slot:actions>
        <x-stock-levels :$item />
    </x-panel>

    <x-panel title="Batches, first expiry first">
        @include('stock.partials.batch-table', ['showMaterial' => false])
    </x-panel>

    <x-panel title="Latest transactions">
        <x-slot:actions><a href="{{ route('stock.entries', ['search' => $item->code]) }}" class="text-sm font-medium text-accent hover:underline">All transactions</a></x-slot:actions>
        @include('stock.partials.entry-table', ['showMaterial' => false, 'showBatch' => true])
    </x-panel>
</x-layouts.app>
