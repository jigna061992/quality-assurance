<x-layouts.app title="Material Batches">
    <x-page-header subtitle="Every delivery of material with its quality status.">
        @can('stock.manage')
            <a href="{{ route('stock.receive') }}" class="btn btn-primary">Receive Stock</a>
        @endcan
    </x-page-header>

    <x-panel>
        <form method="GET" action="{{ route('stock.batches') }}" class="grid gap-4 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_1fr_auto] xl:items-end">
            <x-form-field label="Search" name="search">
                <input class="field" id="search" type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="Batch number or material">
            </x-form-field>
            <x-form-field label="Status" name="batch_status">
                <select class="field" id="batch_status" name="batch_status">
                    <option value="">All</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected(request('batch_status') === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <x-form-field label="Expiry" name="expiring">
                <select class="field" id="expiring" name="expiring">
                    <option value="">Any</option>
                    <option value="1" @selected(request('expiring') === '1')>Within {{ \App\Models\MaterialBatch::EXPIRY_WARNING_DAYS }} days</option>
                </select>
            </x-form-field>
            <div class="flex gap-2">
                <button class="btn">Filter</button>
                @if (request()->hasAny(['search', 'batch_status', 'expiring']))
                    <a href="{{ route('stock.batches') }}" class="btn border-transparent">Clear</a>
                @endif
            </div>
        </form>
        @include('stock.partials.batch-table', ['showMaterial' => true])
    </x-panel>
</x-layouts.app>
