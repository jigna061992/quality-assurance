<x-layouts.app title="Processes">
    <x-page-header subtitle="Manufacturing processes with default times and compatible machine types.">
        @can('processes.manage')
            <a href="{{ route('processes.create') }}" class="btn btn-primary">New process</a>
        @endcan
    </x-page-header>

    <x-panel>
        <x-masters.filters route="processes.index" :$machineGroups />
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Code</th>
                        <th scope="col">Process</th>
                        <th scope="col">Category</th>
                        <th scope="col" class="numeric">Setup (min)</th>
                        <th scope="col" class="numeric">Run (min/piece)</th>
                        <th scope="col" class="numeric">Batch (min)</th>
                        <th scope="col">Machine groups</th>
                        <th scope="col">Inspection</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="actions"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($processes as $record)
                        <tr>
                            <td class="whitespace-nowrap">{{ $record->code }}</td>
                            <td class="min-w-32">{{ $record->name }}<p class="text-xs text-muted">{{ $record->description }}</p></td>
                            <td>{{ $record->category ?? '–' }}</td>
                            <td class="numeric">{{ \App\Support\Decimal::trim($record->default_setup_minutes) }}</td>
                            <td class="numeric">{{ \App\Support\Decimal::trim($record->default_run_minutes_per_piece) }}</td>
                            <td class="numeric">{{ $record->default_batch_minutes !== null ? \App\Support\Decimal::trim($record->default_batch_minutes) : ($record->is_batch_process ? app(\App\Support\Terminology::class)->translate('Set per BOM') : '–') }}</td>
                            <td>{{ $record->machineGroups()->pluck('name')->join(', ') ?: 'None' }}</td>
                            <td>{{ $record->inspection_required ? 'Required' : '–' }}</td>
                            <td><x-status-badge :status="$record->status" /></td>
                            <td class="actions">
                                @can('processes.manage')
                                    <x-masters.row-actions :$record prefix="processes" />
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="py-10 text-center text-muted">No processes match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($processes->hasPages())
            <div class="border-t border-line p-4">{{ $processes->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
