@use('App\Support\Decimal')
<x-layouts.app title="Material Issue">
    <x-page-header subtitle="Released work orders and the material they still need." />
    <x-panel>
        <form method="GET" action="{{ route('work-orders.material-issue') }}" class="flex flex-wrap items-end gap-4 border-b border-line p-4">
            <x-form-field label="Search" name="search" class="min-w-64 flex-1">
                <input class="field" id="search" type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="Number, customer, customer order or product">
            </x-form-field>
            <button class="btn">Filter</button>
        </form>
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead><tr><th scope="col">@term('Work order')</th><th scope="col">Material</th><th scope="col">Unit</th><th scope="col" class="numeric">Required</th><th scope="col" class="numeric">Issued</th><th scope="col" class="numeric">Unused</th><th scope="col" class="numeric">Still to issue</th><th scope="col">Status</th><th scope="col" class="actions"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($orders as $order)
                        @foreach ($balances[$order->id] as $balance)
                            <tr>
                                <td class="min-w-32">@if ($loop->first)<span class="font-medium">{{ $order->number() }}</span><p class="text-xs text-muted">{{ $order->product->name }}, due {{ $order->due_date->format('d M Y') }}</p>@endif</td>
                                <td>{{ $balance['item']->label() }}</td>
                                <td>{{ $balance['item']->unit }}</td>
                                <td class="numeric">{{ Decimal::trim($balance['required']) }}</td>
                                <td class="numeric">{{ Decimal::trim(bcsub($balance['issued'], $balance['returned'], 6)) }}</td>
                                <td class="numeric">{{ Decimal::trim($balance['unused']) }}</td>
                                <td class="numeric font-semibold">{{ Decimal::trim($balance['remaining']) }}</td>
                                <td>@if ($loop->first)<x-status-badge :status="$order->status" />@endif</td>
                                <td class="actions">@if ($loop->first)<a href="{{ route('work-orders.materials', $order) }}" class="font-medium hover:text-accent">Open</a>@endif</td>
                            </tr>
                        @endforeach
                    @empty
                        <tr><td colspan="9" class="py-10 text-center text-muted">@term('No released work orders found.')</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($orders->hasPages())
            <div class="border-t border-line p-4">{{ $orders->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
