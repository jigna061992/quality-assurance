@use('App\Support\Decimal')
<x-layouts.app :title="$order->exists ? 'Edit '.$order->number() : 'Create Work Order'">
    <x-page-header :subtitle="$order->exists ? 'Only drafts can be edited.' : 'Saved as a draft. The number is assigned when you save.'" />

    <form method="POST" action="{{ $order->exists ? route('work-orders.update', $order) : route('work-orders.store') }}" class="flex flex-col gap-6" data-work-order-form data-preview-url="{{ route('work-orders.preview') }}">
        @csrf
        @if ($order->exists)
            @method('PUT')
        @endif
        <x-form-errors />
        <x-panel title="Order">
            <div class="grid gap-4 p-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-form-field label="Order type" name="order_type">
                    <select class="field" id="order_type" name="order_type" required>
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}" @selected(old('order_type', $order->order_type?->value) === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </x-form-field>
                <x-form-field label="Customer name" name="customer_name">
                    <input class="field" id="customer_name" name="customer_name" value="{{ old('customer_name', $order->customer_name) }}" maxlength="255" data-customer-field>
                </x-form-field>
                <x-form-field label="Customer order number" name="customer_order_number">
                    <input class="field" id="customer_order_number" name="customer_order_number" value="{{ old('customer_order_number', $order->customer_order_number) }}" maxlength="100" data-customer-field>
                </x-form-field>
                <x-form-field label="Priority" name="priority">
                    <select class="field" id="priority" name="priority" required>
                        @foreach ($priorities as $priority)
                            <option value="{{ $priority->value }}" @selected(old('priority', $order->priority?->value) === $priority->value)>{{ $priority->label() }}</option>
                        @endforeach
                    </select>
                </x-form-field>
                <x-form-field label="Product" name="product_id" hint="Active finished products with an active BOM." class="sm:col-span-2">
                    <select class="field" id="product_id" name="product_id" required>
                        <option value="">Select</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected(old('product_id', $order->product_id) == $product->id)>{{ $product->label() }} (@term('BOM version') {{ $product->activeBom->version }})</option>
                        @endforeach
                    </select>
                </x-form-field>
                <x-form-field label="Planned start date" name="start_date">
                    <input class="field" id="start_date" type="date" name="start_date" value="{{ old('start_date', $order->start_date?->toDateString()) }}" required>
                </x-form-field>
                <x-form-field label="Due date" name="due_date">
                    <input class="field" id="due_date" type="date" name="due_date" value="{{ old('due_date', $order->due_date?->toDateString()) }}" required>
                </x-form-field>
                <x-form-field label="Order quantity" name="order_quantity">
                    <input class="field" id="order_quantity" name="order_quantity" value="{{ old('order_quantity', $order->order_quantity === null ? '' : Decimal::trim($order->order_quantity)) }}" inputmode="decimal" autocomplete="off" required>
                </x-form-field>
                <x-form-field label="Extra quantity" name="extra_quantity" hint="To cover expected rejects.">
                    <input class="field" id="extra_quantity" name="extra_quantity" value="{{ old('extra_quantity', Decimal::trim($order->extra_quantity)) }}" inputmode="decimal" autocomplete="off">
                </x-form-field>
                <div class="flex flex-col gap-1">
                    <span class="text-sm font-medium">Planned quantity</span>
                    <output class="field bg-canvas font-semibold" for="order_quantity extra_quantity" data-planned>{{ $order->exists ? Decimal::trim($order->planned_quantity) : '–' }}</output>
                </div>
                <x-form-field label="Notes (optional)" name="notes" class="sm:col-span-2 xl:col-span-4">
                    <textarea class="field" id="notes" name="notes" rows="2" maxlength="2000">{{ old('notes', $order->notes) }}</textarea>
                </x-form-field>
                <x-custom-fields module="work_order" :values="$order->custom_values" />
            </div>
        </x-panel>

        <div class="flex flex-col gap-6" data-preview aria-live="polite"></div>

        <div class="flex justify-end gap-2">
            <a href="{{ $order->exists ? route('work-orders.show', $order) : route('work-orders.index') }}" class="btn">Cancel</a>
            <button class="btn btn-primary">Save draft</button>
        </div>
    </form>
</x-layouts.app>
