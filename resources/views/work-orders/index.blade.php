@use('App\Support\Decimal')
<x-layouts.app title="Work Orders">
    <x-page-header subtitle="Production orders for customers and for stock.">
        @can('work_orders.create')
            <a href="{{ route('work-orders.create') }}" class="btn btn-primary">@term('Create Work Order')</a>
        @endcan
    </x-page-header>

    <x-panel>
        <form method="GET" action="{{ route('work-orders.index') }}" class="grid gap-4 border-b border-line p-4 sm:grid-cols-2 lg:grid-cols-4 lg:items-end">
            <x-form-field label="Search" name="search" class="sm:col-span-2">
                <input class="field" id="search" type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="Number, customer, customer order or product">
            </x-form-field>
            <x-form-field label="Status" name="status">
                <select class="field" id="status" name="status">
                    <option value="">All</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <x-form-field label="Customer" name="customer">
                <select class="field" id="customer" name="customer">
                    <option value="">All</option>
                    @foreach ($customers as $customer)
                        <option @selected(request('customer') === $customer)>{{ $customer }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <x-form-field label="Product" name="product_id">
                <select class="field" id="product_id" name="product_id">
                    <option value="">All</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" @selected(request('product_id') == $product->id)>{{ $product->label() }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <x-form-field label="Due until" name="due_until">
                <input class="field" id="due_until" type="date" name="due_until" value="{{ request('due_until') }}">
            </x-form-field>
            <x-form-field label="Show" name="late">
                <select class="field" id="late" name="late">
                    <option value="">All orders</option>
                    <option value="1" @selected(request('late') === '1')>Late orders</option>
                </select>
            </x-form-field>
            <div class="flex gap-2">
                <button class="btn">Filter</button>
                @if (request()->hasAny(['search', 'status', 'customer', 'product_id', 'due_until', 'late']))
                    <a href="{{ route('work-orders.index') }}" class="btn border-transparent">Clear</a>
                @endif
            </div>
        </form>

        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">@term('Work order')</th>
                        <th scope="col">Customer</th>
                        <th scope="col">Product</th>
                        <th scope="col" class="numeric">Order qty</th>
                        <th scope="col" class="numeric">Planned</th>
                        <th scope="col">Start and due</th>
                        <th scope="col">Status</th>
                        <th scope="col">Progress</th>
                        <th scope="col" class="actions"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('work-orders.show', $order) }}" class="font-medium text-accent hover:underline">{{ $order->number() }}</a><p class="text-xs text-muted">{{ $order->priority->label() }} priority</p></td>
                            <td class="min-w-28">{{ $order->customer_name ?? 'For stock' }}@if ($order->customer_order_number)<p class="text-xs text-muted">{{ $order->customer_order_number }}</p>@endif</td>
                            <td class="min-w-32">{{ $order->product->name }}<p class="text-xs text-muted">{{ $order->bom->number() }}</p></td>
                            <td class="numeric">{{ Decimal::trim($order->order_quantity) }}</td>
                            <td class="numeric font-medium">{{ Decimal::trim($order->planned_quantity) }}</td>
                            <td class="whitespace-nowrap">{{ $order->start_date->format('d M Y') }}<p @class(['text-xs', 'font-medium text-danger' => $order->isLate(), 'text-muted' => ! $order->isLate()])>Due {{ $order->due_date->format('d M Y') }}{{ $order->isLate() ? ', late' : '' }}</p></td>
                            <td><x-status-badge :status="$order->status" /></td>
                            <td><x-progress-bar :percent="$progress[$order->id]" label="Progress of {{ $order->number() }}" /></td>
                            <td class="actions">
                                <div class="flex justify-end gap-x-4">
                                    <a href="{{ route('work-orders.show', $order) }}" class="font-medium hover:text-accent">View</a>
                                    @if ($order->isDraft())
                                        @can('work_orders.create')
                                            <a href="{{ route('work-orders.edit', $order) }}" class="font-medium hover:text-accent">Edit</a>
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-10 text-center text-muted">@term('No work orders found.')</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($orders->hasPages())
            <div class="border-t border-line p-4">{{ $orders->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
