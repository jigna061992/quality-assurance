<x-layouts.app title="Machine types">
    <x-page-header subtitle="Kinds of machine and the processes each can run.">
        @can('machine_types.manage')
            <a href="{{ route('machine-types.create') }}" class="btn btn-primary">New machine type</a>
        @endcan
    </x-page-header>

    <x-masters.machine-tabs />

    <x-panel>
        <x-masters.filters route="machine-types.index" :$machineGroups />
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Code</th>
                        <th scope="col">Machine type</th>
                        <th scope="col">Group</th>
                        <th scope="col">Compatible processes</th>
                        <th scope="col">Capacity</th>
                        <th scope="col" class="numeric">Machines</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="actions"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($machineTypes as $record)
                        <tr>
                            <td class="whitespace-nowrap">{{ $record->code }}</td>
                            <td class="min-w-48">{{ $record->name }}<p class="text-xs text-muted">{{ $record->description }}</p></td>
                            <td>{{ $record->machineGroup->name }}</td>
                            <td>{{ $record->processes->pluck('name')->join(', ') ?: 'None' }}</td>
                            <td class="whitespace-nowrap">{{ $record->capacity === null ? '–' : \App\Support\Decimal::trim($record->capacity).' '.$record->capacity_unit }}</td>
                            <td class="numeric">{{ $record->machines_count }}</td>
                            <td><x-status-badge :status="$record->status" /></td>
                            <td class="actions">
                                @can('machine_types.manage')
                                    <x-masters.row-actions :$record prefix="machine-types" />
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-10 text-center text-muted">No machine types match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($machineTypes->hasPages())
            <div class="border-t border-line p-4">{{ $machineTypes->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
