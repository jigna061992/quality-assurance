<x-layouts.app title="Stock Transactions">
    <x-page-header subtitle="The stock ledger. Entries cannot be changed; correct a mistake with an adjustment on the batch." />

    <x-panel>
        <form method="GET" action="{{ route('stock.entries') }}" class="grid gap-4 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_auto] xl:items-end">
            <x-form-field label="Search" name="search">
                <input class="field" id="search" type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="Material, batch or reference">
            </x-form-field>
            <x-form-field label="Transaction" name="entry_type">
                <select class="field" id="entry_type" name="entry_type">
                    <option value="">All</option>
                    @foreach ($types as $type)
                        <option value="{{ $type->value }}" @selected(request('entry_type') === $type->value)>{{ $type->label() }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <div class="flex gap-2">
                <button class="btn">Filter</button>
                @if (request()->hasAny(['search', 'entry_type']))
                    <a href="{{ route('stock.entries') }}" class="btn border-transparent">Clear</a>
                @endif
            </div>
        </form>
        @include('stock.partials.entry-table', ['showMaterial' => true, 'showBatch' => true])
        @if ($entries->hasPages())
            <div class="border-t border-line p-4">{{ $entries->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
