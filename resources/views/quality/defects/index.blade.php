<x-layouts.app title="Defect Master">
    <x-page-header subtitle="Reasons for rejecting pieces, and the process each belongs to.">
        @can('quality.manage_defects')
            <a href="{{ route('quality.defects.create') }}" class="btn btn-primary">New defect</a>
        @endcan
    </x-page-header>

    <x-panel>
        <x-masters.filters route="quality.defects.index" />
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead><tr><th scope="col">Code</th><th scope="col">Defect</th><th scope="col">Related process</th><th scope="col">Status</th><th scope="col" class="actions"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($defects as $record)
                        <tr>
                            <td class="whitespace-nowrap">{{ $record->code }}</td>
                            <td class="min-w-48">{{ $record->name }}<p class="text-xs text-muted">{{ $record->description }}</p></td>
                            <td>{{ $record->process?->name ?? 'General' }}</td>
                            <td><x-status-badge :status="$record->status" /></td>
                            <td class="actions">
                                @can('quality.manage_defects')
                                    <x-masters.row-actions :$record prefix="quality.defects" consequence="Inspectors can no longer select it." />
                                    <form method="POST" action="{{ route('quality.defects.destroy', $record) }}" class="pt-1 text-right" data-confirm="Delete {{ $record->label() }}? Defects that an inspection used cannot be deleted.">
                                        @csrf
                                        @method('DELETE')
                                        <button class="cursor-pointer font-medium text-danger hover:underline">Delete</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-10 text-center text-muted">No defects found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($defects->hasPages())
            <div class="border-t border-line p-4">{{ $defects->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
