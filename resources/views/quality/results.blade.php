<x-layouts.app title="Inspection Results">
    <x-page-header subtitle="Submitted final inspections. A result cannot be changed afterwards; a correction is a new inspection." />
    <x-panel>
        <form method="GET" action="{{ route('quality.results') }}" class="flex flex-wrap items-end gap-4 border-b border-line p-4">
            <x-form-field label="Search" name="search" class="min-w-64 flex-1">
                <input class="field" id="search" type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="@term('Work order, customer or product')">
            </x-form-field>
            <x-form-field label="Status" name="status">
                <select class="field" id="status" name="status">
                    <option value="">All</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <button class="btn">Filter</button>
        </form>
        @include('quality.partials.inspection-table', ['showOrder' => true])
        @if ($inspections->hasPages())
            <div class="border-t border-line p-4">{{ $inspections->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
