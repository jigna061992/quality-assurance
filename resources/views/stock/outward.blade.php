@use('App\Support\Decimal')
<x-layouts.app title="Stock Outward">
    <x-page-header subtitle="Issues material to a released work order. Batches are taken first expiry first; choose them yourself on the Material Issue page." />

    <x-panel>
        <form method="GET" action="{{ route('stock.outward') }}" class="flex flex-wrap items-end gap-4 p-4">
            <x-form-field label="Work order" name="work_order_id" class="w-full sm:w-96">
                <select class="field" id="work_order_id" name="work_order_id" required data-submit-on-change>
                    <option value="">Select</option>
                    @foreach ($orders as $option)
                        <option value="{{ $option->id }}" @selected($order?->is($option))>{{ $option->number() }}: {{ $option->product->name }}, {{ Decimal::trim($option->planned_quantity) }} {{ $option->unit }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <button class="btn">Show materials</button>
            @if ($orders->isEmpty())
                <p class="w-full text-sm text-muted">@term('No released work orders found.')</p>
            @endif
        </form>
    </x-panel>

    @if ($order)
        @if ($inactiveMaterials->isNotEmpty())
            <p class="rounded-lg border border-warning/30 bg-warning/10 px-4 py-3 text-sm text-warning">Deactivated, so it cannot be issued: {{ $inactiveMaterials->join(', ') }}.</p>
        @endif

        @if ($materials->isEmpty())
            <x-panel><x-empty-state title="Nothing to issue" icon="package">@term('All material of this work order is issued.')</x-empty-state></x-panel>
        @else
            <form method="POST" action="{{ route('stock.outward.store') }}" class="flex max-w-4xl flex-col gap-6" data-outward-form>
                @csrf
                <x-submission-key />
                <input type="hidden" name="work_order_id" value="{{ $order->id }}">
                @error('work_order_id') <p role="alert" class="text-sm text-danger">@term($message)</p> @enderror
                <x-panel :title="$order->number()">
                    <div class="grid gap-4 p-4 sm:grid-cols-2">
                        <x-form-field label="Material" name="item_id" class="sm:col-span-2">
                            <select class="field" id="item_id" name="item_id" required @error('item_id') aria-invalid="true" @enderror>
                                <option value="">Select</option>
                                @foreach ($materials as $itemId => $material)
                                    <option value="{{ $itemId }}" data-unit="{{ $material['item']->unit }}" data-remaining="{{ Decimal::trim($material['remaining']) }}" @selected(old('item_id') == $itemId || $materials->count() === 1)>{{ $material['item']->label() }}: {{ Decimal::trim($material['remaining']) }} {{ $material['item']->unit }} still to issue, {{ Decimal::trim($material['item']->stock_usable) }} available</option>
                                @endforeach
                            </select>
                        </x-form-field>
                        @foreach (['requested_quantity' => 'Requested quantity', 'issued_quantity' => 'Issued quantity'] as $name => $label)
                            <x-form-field :$label :$name>
                                <div class="flex items-center gap-2">
                                    <input class="field" id="{{ $name }}" name="{{ $name }}" value="{{ old($name) }}" inputmode="decimal" autocomplete="off" required @error($name) aria-invalid="true" @enderror>
                                    <span class="w-12 text-sm text-muted" data-unit-label></span>
                                </div>
                            </x-form-field>
                        @endforeach
                        <x-form-field label="Issue date" name="entry_date">
                            <input class="field" id="entry_date" type="date" name="entry_date" value="{{ old('entry_date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required @error('entry_date') aria-invalid="true" @enderror>
                        </x-form-field>
                        <x-form-field label="Issued by" name="issued_by">
                            <input class="field" id="issued_by" value="{{ auth()->user()->name }}" disabled>
                        </x-form-field>
                        <x-form-field label="Remarks (optional)" name="notes" class="sm:col-span-2">
                            <textarea class="field" id="notes" name="notes" rows="2" maxlength="1000" @error('notes') aria-invalid="true" @enderror>{{ old('notes') }}</textarea>
                        </x-form-field>
                    </div>
                </x-panel>
                <div class="flex justify-end gap-2">
                    <a href="{{ route('work-orders.materials', $order) }}" class="btn">Choose batches</a>
                    <button class="btn btn-primary">Issue material</button>
                </div>
            </form>
        @endif
    @endif
</x-layouts.app>
