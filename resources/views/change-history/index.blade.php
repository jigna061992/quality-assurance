<x-layouts.app title="Change History">
    <x-page-header subtitle="Who changed master data and stock, with the old and new values. The history cannot be edited." />

    <x-panel>
        <form method="GET" action="{{ route('change-history') }}" class="grid gap-4 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_auto] xl:items-end">
            <x-form-field label="Search" name="search">
                <input class="field" id="search" type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="Code, name or batch">
            </x-form-field>
            <x-form-field label="Show" name="record_type">
                <select class="field" id="record_type" name="record_type">
                    <option value="">All</option>
                    @foreach ($types as $type => $label)
                        <option value="{{ $type }}" @selected(request('record_type') === $type)>{{ $label }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <div class="flex gap-2">
                <button class="btn">Filter</button>
                @if (request()->hasAny(['search', 'record_type']))
                    <a href="{{ route('change-history') }}" class="btn border-transparent">Clear</a>
                @endif
            </div>
        </form>
        <x-change-table :$logs />
        @if ($logs->hasPages())
            <div class="border-t border-line p-4">{{ $logs->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
