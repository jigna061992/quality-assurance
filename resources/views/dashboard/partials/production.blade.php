@use('App\Support\Decimal')
<x-panel title="Current Production Activity">
    <div class="relative overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th scope="col">@term('Work order')</th>
                    <th scope="col">Product</th>
                    <th scope="col" class="numeric">Planned</th>
                    <th scope="col" class="numeric">Completed</th>
                    <th scope="col">Current process</th>
                    <th scope="col">Machine</th>
                    <th scope="col">Status</th>
                    <th scope="col">Due date</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($activeOrders as $order)
                    @php($flow = new \App\Support\ProductionFlow($order))
                    @php($step = $order->steps->first(fn ($step) => bccomp($flow->totalWaitingAt($step), '0', 6) > 0))
                    <tr>
                        <td class="whitespace-nowrap"><a href="{{ auth()->user()->can('work_orders.view') ? route('work-orders.show', $order) : route('work-orders.progress') }}" class="font-medium text-accent hover:underline">{{ $order->number() }}</a></td>
                        <td>{{ $order->product->name }}</td>
                        <td class="numeric">{{ Decimal::trim($order->planned_quantity) }}</td>
                        <td class="numeric">{{ Decimal::trim($flow->finished()) }}</td>
                        <td>{{ $step?->process_name ?? 'Final inspection' }}</td>
                        <td>{{ $step?->machine?->code ?? '–' }}</td>
                        <td><x-status-badge :status="$order->status" /></td>
                        <td @class(['whitespace-nowrap', 'font-medium text-danger' => $order->isLate()])>{{ $order->due_date->format('d M Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-10 text-center text-muted">@term('No released work orders.')</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-panel>
