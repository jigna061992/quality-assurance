<x-layouts.app title="Machines">
    <x-page-header subtitle="Physical machines installed in the factory.">
        @can('machines.manage')
            <a href="{{ route('machines.create') }}" class="btn btn-primary">New machine</a>
        @endcan
    </x-page-header>

    <x-masters.machine-tabs />

    <x-panel>
        <x-masters.filters route="machines.index" :$machineGroups />
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Code</th>
                        <th scope="col">Machine</th>
                        <th scope="col">Type</th>
                        <th scope="col">Group</th>
                        <th scope="col">Capacity</th>
                        <th scope="col">Availability</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="actions"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($machines as $record)
                        <tr>
                            <td class="whitespace-nowrap">{{ $record->code }}</td>
                            <td class="min-w-48">{{ $record->name }}<p class="text-xs text-muted">{{ $record->description }}</p>@if ($record->specifications)<p class="text-xs whitespace-pre-line text-muted">{{ $record->specifications }}</p>@endif</td>
                            <td>{{ $record->machineType->name }}</td>
                            <td>{{ $record->machineType->machineGroup->name }}</td>
                            <td class="whitespace-nowrap">{{ $record->capacity === null ? '–' : \App\Support\Decimal::trim($record->capacity).' '.$record->capacity_unit }}</td>
                            <td><x-status-badge :status="$record->availability" /></td>
                            <td><x-status-badge :status="$record->status" /></td>
                            <td class="actions">
                                @can('machines.manage')
                                    <x-masters.row-actions :$record prefix="machines" />
                                    <form method="POST" action="{{ route('machines.destroy', $record) }}" class="pt-1 text-right" data-confirm="Delete {{ $record->label() }}? Machines that are in use cannot be deleted.">
                                        @csrf
                                        @method('DELETE')
                                        <button class="cursor-pointer font-medium text-danger hover:underline">Delete</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-10 text-center text-muted">No machines found. Register the machines installed in your factory here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($machines->hasPages())
            <div class="border-t border-line p-4">{{ $machines->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
