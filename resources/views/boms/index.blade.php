<x-layouts.app title="Bills of Materials">
    <x-page-header subtitle="All products and versions. Open a BOM for its tree, routing and change history.">
        @can('boms.create')
            <a href="{{ route('boms.create') }}" class="btn btn-primary">@term('New BOM')</a>
        @endcan
    </x-page-header>

    <x-panel>
        <form method="GET" action="{{ route('boms.index') }}" class="grid gap-4 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-[2fr_2fr_1fr_1fr_auto] xl:items-end">
            <x-form-field label="Search" name="search">
                <input class="field" id="search" type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="@term('BOM number or product')">
            </x-form-field>
            <x-form-field label="Product" name="product_id">
                <select class="field" id="product_id" name="product_id">
                    <option value="">All products</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" @selected(request('product_id') == $product->id)>{{ $product->label() }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <x-form-field label="Version" name="version">
                <input class="field" id="version" type="number" min="1" name="version" value="{{ request('version') }}">
            </x-form-field>
            <x-form-field label="Status" name="status">
                <select class="field" id="status" name="status">
                    <option value="">All</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <div class="flex gap-2">
                <button class="btn">Filter</button>
                @if (request()->hasAny(['search', 'product_id', 'version', 'status']))
                    <a href="{{ route('boms.index') }}" class="btn border-transparent">Clear</a>
                @endif
            </div>
        </form>

        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">@term('BOM number')</th>
                        <th scope="col">Product</th>
                        <th scope="col" class="numeric">Version</th>
                        <th scope="col" class="numeric">Base qty</th>
                        <th scope="col">Unit</th>
                        <th scope="col">Status</th>
                        <th scope="col">Effective</th>
                        <th scope="col" class="numeric">Materials</th>
                        <th scope="col" class="numeric">Steps</th>
                        <th scope="col" class="actions"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($boms as $bom)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('boms.show', $bom) }}" class="font-medium text-accent hover:underline">{{ $bom->number() }}</a></td>
                            <td>{{ $bom->product->name }}</td>
                            <td class="numeric">{{ $bom->version }}</td>
                            <td class="numeric">{{ \App\Support\Decimal::trim($bom->base_quantity) }}</td>
                            <td>{{ $bom->unit }}</td>
                            <td><x-status-badge :status="$bom->status" /></td>
                            <td class="whitespace-nowrap">{{ $bom->effective_date->format('d M Y') }}</td>
                            <td class="numeric">{{ $bom->items_count }}</td>
                            <td class="numeric">{{ $bom->routing_steps_count }}</td>
                            <td class="actions">
                                <div class="flex w-32 flex-wrap gap-x-4 gap-y-1 whitespace-nowrap">
                                    <a href="{{ route('boms.show', $bom) }}" class="font-medium hover:text-accent">View</a>
                                    @can('boms.view_tree')
                                        <a href="{{ route('boms.tree', $bom) }}" class="font-medium hover:text-accent">Tree</a>
                                    @endcan
                                    @if ($bom->isDraft())
                                        @can('boms.update_draft')
                                            <a href="{{ route('boms.edit', $bom) }}" class="font-medium hover:text-accent">Edit</a>
                                        @endcan
                                        @can('boms.activate')
                                            @include('boms.partials.activate-form', ['bom' => $bom, 'buttonClass' => 'cursor-pointer font-medium hover:text-accent'])
                                        @endcan
                                    @endif
                                    @can('boms.create')
                                        <form method="POST" action="{{ route('boms.versions.store', $bom) }}" data-confirm="Create a new draft version from {{ $bom->number() }}?">
                                            @csrf
                                            <button class="cursor-pointer font-medium hover:text-accent">New version</button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="py-10 text-center text-muted">@term('No BOMs match these filters.')</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($boms->hasPages())
            <div class="border-t border-line p-4">{{ $boms->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
