<x-layouts.app title="Inspection Plans">
    <x-page-header subtitle="What the final inspection checks for each product. One plan per product is active.">
        @can('quality.manage_plans')
            <a href="{{ route('quality.inspection-plans.create') }}" class="btn btn-primary">New inspection plan</a>
        @endcan
    </x-page-header>

    <x-panel>
        <x-masters.filters route="quality.inspection-plans.index" />
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead><tr><th scope="col">Code</th><th scope="col">Inspection</th><th scope="col">Product</th><th scope="col">Stage</th><th scope="col">Parameters</th><th scope="col">Status</th><th scope="col" class="actions"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($plans as $record)
                        <tr>
                            <td class="whitespace-nowrap">{{ $record->code }}</td>
                            <td class="min-w-48">{{ $record->name }}<p class="text-xs text-muted">{{ $record->description }}</p></td>
                            <td class="min-w-32">{{ $record->item->label() }}</td>
                            <td>Final</td>
                            <td class="min-w-56">
                                @foreach ($record->items as $line)
                                    <p>{{ $line->parameter }}: {{ $line->limits() }} <span class="text-xs text-muted">({{ $line->sample_size }} {{ Str::plural('sample', $line->sample_size) }})</span></p>
                                @endforeach
                            </td>
                            <td><x-status-badge :status="$record->status" /></td>
                            <td class="actions">
                                @can('quality.manage_plans')
                                    <x-masters.row-actions :$record prefix="quality.inspection-plans" consequence="Its product cannot be inspected until another plan is active." />
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-10 text-center text-muted">No inspection plans found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($plans->hasPages())
            <div class="border-t border-line p-4">{{ $plans->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
