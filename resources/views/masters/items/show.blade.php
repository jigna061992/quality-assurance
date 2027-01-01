@use('App\Support\Decimal')
<x-layouts.app :title="$item->label()">
    <x-page-header :subtitle="$item->type->label()">
        <a href="{{ route('items.index') }}" class="btn">Back to items</a>
        @can('items.manage')
            <form method="POST" action="{{ route('items.status', $item) }}" @if ($item->isActive()) data-confirm="Deactivate {{ $item->label() }}? @term('It can no longer be selected for new BOMs or receipts.')" @endif>
                @csrf
                @method('PATCH')
                <button class="btn">{{ $item->isActive() ? 'Deactivate' : 'Activate' }}</button>
            </form>
            <a href="{{ route('items.edit', $item) }}" class="btn btn-primary">Edit</a>
        @endcan
    </x-page-header>

    <x-panel title="Item details">
        <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-3 xl:grid-cols-4">
            <div><dt class="text-muted">Code</dt><dd class="pt-1 font-medium">{{ $item->code }}</dd></div>
            <div><dt class="text-muted">Name</dt><dd class="pt-1 font-medium">{{ $item->name }}</dd></div>
            <div><dt class="text-muted">Type</dt><dd class="pt-1">{{ $item->type->label() }}</dd></div>
            <div><dt class="text-muted">Category</dt><dd class="pt-1">{{ $item->category ?? '–' }}</dd></div>
            <div><dt class="text-muted">Unit</dt><dd class="pt-1">{{ $item->unit }}</dd></div>
            <div><dt class="text-muted">Minimum stock level</dt><dd class="pt-1">{{ Decimal::trim($item->minimum_stock) }} {{ $item->unit }}</dd></div>
            <div><dt class="text-muted">Expiry tracking</dt><dd class="pt-1">{{ $item->tracks_expiry ? 'Required' : 'Not required' }}</dd></div>
            <div><dt class="text-muted">Status</dt><dd class="pt-1"><x-status-badge :status="$item->status" /></dd></div>
            @foreach (['Material type' => $item->material_type, 'Grade' => $item->grade, 'Dimensions' => $item->dimensions(), 'Other dimensions' => $item->other_dimensions] as $label => $value)
                @if ($value)
                    <div><dt class="text-muted">{{ $label }}</dt><dd class="pt-1 break-words">{{ $value }}</dd></div>
                @endif
            @endforeach
            @if ($item->specification)
                <div class="col-span-full"><dt class="text-muted">Specification</dt><dd class="max-w-prose pt-1 whitespace-pre-line">{{ $item->specification }}</dd></div>
            @endif
            @if ($item->description)
                <div class="col-span-full"><dt class="text-muted">Description</dt><dd class="max-w-prose pt-1 whitespace-pre-line">{{ $item->description }}</dd></div>
            @endif
        </dl>
    </x-panel>

    @if ($item->isProduct())
        @can('stock.view')
            <x-panel title="Finished goods stock">
                <x-slot:actions><a href="{{ route('stock.batches', ['search' => $item->code]) }}" class="text-sm font-medium text-accent hover:underline">Batches</a></x-slot:actions>
                <x-stock-levels :$item />
            </x-panel>
        @endcan
    @else
        @can('stock.view')
            <x-panel title="Stock">
                <x-slot:actions>
                    <div class="flex items-center gap-4"><x-status-badge :status="$item->stockStatus()" /><a href="{{ route('stock.show', $item) }}" class="text-sm font-medium text-accent hover:underline">Batches and transactions</a></div>
                </x-slot:actions>
                <x-stock-levels :$item />
            </x-panel>
        @endcan
    @endif

    @can('boms.view')
        <x-panel title="BOMs with this item">
            @if ($boms->isEmpty())
                <x-empty-state title="No BOMs" icon="network">@term('This item is not used in a BOM yet.')</x-empty-state>
            @else
                <ul class="divide-y divide-line text-sm">
                    @foreach ($boms as $bom)
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3">
                            <a href="{{ route('boms.show', $bom) }}" class="font-medium text-accent hover:underline">{{ $bom->number() }}</a>
                            <span class="flex-1">{{ $bom->product->name }}</span>
                            <x-status-badge :status="$bom->status" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-panel>
    @endcan
</x-layouts.app>
