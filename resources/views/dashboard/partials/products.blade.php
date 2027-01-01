@use('App\Support\Decimal')
@php($shownMaterials = 5)
<x-panel title="Product & Material Overview">
    <div class="relative overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th scope="col">Product</th>
                    <th scope="col">Code</th>
                    <th scope="col">Type</th>
                    <th scope="col">@term('BOM')</th>
                    <th scope="col">@term('BOM status')</th>
                    <th scope="col">Raw material</th>
                    <th scope="col" class="numeric">Required</th>
                    <th scope="col">Unit</th>
                    <th scope="col" class="numeric">Available stock</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($products as $product)
                    @php($bom = $product->currentBom)
                    @php($lines = $bom?->items->take($shownMaterials) ?? collect())
                    @php($rows = max(1, $lines->count()))
                    <tr>
                        <td rowspan="{{ $rows }}" class="min-w-32 font-medium">{{ $product->name }}</td>
                        <td rowspan="{{ $rows }}" class="whitespace-nowrap">{{ $product->code }}</td>
                        <td rowspan="{{ $rows }}">{{ ucfirst($product->type->value) }}</td>
                        <td rowspan="{{ $rows }}" class="whitespace-nowrap">
                            @if ($bom)
                                <a href="{{ route('boms.show', $bom) }}" class="font-medium text-accent hover:underline">{{ $bom->number() }}</a>
                                <p class="text-xs text-muted">For {{ Decimal::trim($bom->base_quantity) }} {{ $bom->unit }}</p>
                                @if ($bom->items->count() > $shownMaterials)
                                    <p class="text-xs text-muted">{{ $bom->items->count() - $shownMaterials }} more materials</p>
                                @endif
                            @else
                                <span class="text-muted">@term('No BOM')</span>
                            @endif
                        </td>
                        <td rowspan="{{ $rows }}">@if ($bom)<x-status-badge :status="$bom->status" />@else – @endif</td>
                        @include('dashboard.partials.material-cells', ['line' => $lines->first()])
                    </tr>
                    @foreach ($lines->skip(1) as $line)
                        <tr>@include('dashboard.partials.material-cells')</tr>
                    @endforeach
                @empty
                    <tr><td colspan="9" class="py-10 text-center text-muted">No product has been registered yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($products->hasPages())
        <div class="border-t border-line p-4">{{ $products->links() }}</div>
    @endif
</x-panel>
