<x-layouts.app title="Work Order History">
    <x-page-header subtitle="Every status change with its user, date and reason." />
    <x-panel>
        <form method="GET" action="{{ route('work-orders.history') }}" class="grid gap-4 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_auto] xl:items-end">
            <x-form-field label="Search" name="search">
                <input class="field" id="search" type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="Number, customer, customer order or product">
            </x-form-field>
            <x-form-field label="Changed to" name="status">
                <select class="field" id="status" name="status">
                    <option value="">All</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <div class="flex gap-2">
                <button class="btn">Filter</button>
                @if (request()->hasAny(['search', 'status']))
                    <a href="{{ route('work-orders.history') }}" class="btn border-transparent">Clear</a>
                @endif
            </div>
        </form>
        @include('work-orders.partials.log-table', ['showOrder' => true])
        @if ($logs->hasPages())
            <div class="border-t border-line p-4">{{ $logs->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
