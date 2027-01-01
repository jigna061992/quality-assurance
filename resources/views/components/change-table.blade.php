@props(['logs', 'showRecord' => true])
{{-- Lines of the audit log; load the relation user. --}}
<div class="relative overflow-x-auto">
    <table class="data-table">
        <thead>
            <tr>
                <th scope="col">Date and time</th>
                <th scope="col">User</th>
                @if ($showRecord)
                    <th scope="col">Record</th>
                @endif
                <th scope="col">Action</th>
                <th scope="col">Changes</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td class="whitespace-nowrap">{{ $log->created_at->format('d M Y H:i') }}</td>
                    <td>{{ $log->user?->name ?? 'System' }}</td>
                    @if ($showRecord)
                        <td class="min-w-40 font-medium">{{ $log->record_label }}</td>
                    @endif
                    <td class="whitespace-nowrap">{{ $log->actionLabel() }}</td>
                    <td class="min-w-64">
                        @forelse ($log->changes() as $change)
                            <p class="text-xs break-words">{{ $change }}</p>
                        @empty
                            –
                        @endforelse
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-10 text-center text-muted">No changes recorded yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
