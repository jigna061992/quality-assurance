<x-layouts.app title="Machine groups">
    <x-page-header subtitle="Groups that machine types belong to.">
        @can('machine_groups.manage')
            <a href="{{ route('machine-groups.create') }}" class="btn btn-primary">New machine group</a>
        @endcan
    </x-page-header>

    <x-masters.machine-tabs />

    <x-panel>
        <x-masters.filters route="machine-groups.index" />
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Code</th>
                        <th scope="col">Name</th>
                        <th scope="col" class="numeric">Machine types</th>
                        <th scope="col" class="numeric">Machines</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="actions"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($machineGroups as $record)
                        <tr>
                            <td class="whitespace-nowrap">{{ $record->code }}</td>
                            <td class="min-w-48">{{ $record->name }}<p class="text-xs text-muted">{{ $record->description }}</p></td>
                            <td class="numeric">{{ $record->machine_types_count }}</td>
                            <td class="numeric">{{ $record->machines_count }}</td>
                            <td><x-status-badge :status="$record->status" /></td>
                            <td class="actions">
                                @can('machine_groups.manage')
                                    <x-masters.row-actions :$record prefix="machine-groups" />
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-muted">No machine groups match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($machineGroups->hasPages())
            <div class="border-t border-line p-4">{{ $machineGroups->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
