@use('App\Support\Decimal')
<x-layouts.app :title="match ($onlyType) { null => 'Items', \App\Enums\ItemType::Material => 'Raw Materials', \App\Enums\ItemType::Product => 'Finished Products' }">
    <x-page-header subtitle="Item Master: materials and products with their unit and minimum stock.">
        @can('items.manage')
            <a href="{{ route('items.create') }}" class="btn btn-primary">Add Item</a>
        @endcan
    </x-page-header>

    <x-panel>
        <form method="GET" action="{{ url()->current() }}" class="grid gap-4 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_1fr_1fr_auto] xl:items-end">
            <x-form-field label="Search" name="search">
                <input class="field" id="search" type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="Code or name">
            </x-form-field>
            @if ($onlyType === null)
                <x-form-field label="Type" name="type">
                    <select class="field" id="type" name="type">
                        <option value="">All</option>
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}" @selected(request('type') === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </x-form-field>
            @endif
            <x-form-field label="Category" name="category">
                <select class="field" id="category" name="category">
                    <option value="">All</option>
                    @foreach ($categories as $category)
                        <option @selected(request('category') === $category)>{{ $category }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <x-form-field label="Status" name="status">
                <select class="field" id="status" name="status">
                    <option value="">All</option>
                    @foreach (\App\Enums\RecordStatus::cases() as $status)
                        <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <div class="flex gap-2">
                <button class="btn">Filter</button>
                @if (request()->hasAny(['search', 'type', 'category', 'status']))
                    <a href="{{ url()->current() }}" class="btn border-transparent">Clear</a>
                @endif
            </div>
        </form>

        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Code</th>
                        <th scope="col">Name</th>
                        <th scope="col">Type</th>
                        <th scope="col">Category</th>
                        <th scope="col">Unit</th>
                        <th scope="col" class="numeric">Usable stock</th>
                        <th scope="col" class="numeric">Minimum</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="actions"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td class="whitespace-nowrap">{{ $item->code }}</td>
                            <td class="min-w-32 font-medium">{{ $item->name }}</td>
                            <td class="whitespace-nowrap">{{ $item->type->label() }}</td>
                            <td>{{ $item->category ?? '–' }}</td>
                            <td>{{ $item->unit }}</td>
                            @if ($item->isProduct())
                                <td class="numeric">{{ Decimal::trim($item->stock_usable) }}</td>
                                <td class="numeric text-muted">–</td>
                            @else
                                <td class="numeric">{{ Decimal::trim($item->stock_usable) }}<p class="pt-1"><x-status-badge :status="$item->stockStatus()" /></p></td>
                                <td class="numeric">{{ Decimal::trim($item->minimum_stock) }}</td>
                            @endif
                            <td><x-status-badge :status="$item->status" /></td>
                            <td class="actions">
                                <div class="flex flex-wrap justify-end gap-x-4 gap-y-1">
                                    <a href="{{ route('items.show', $item) }}" class="font-medium hover:text-accent">View</a>
                                    @can('items.manage')
                                        <a href="{{ route('items.edit', $item) }}" class="font-medium hover:text-accent">Edit</a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-10 text-center text-muted">No items match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($items->hasPages())
            <div class="border-t border-line p-4">{{ $items->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
