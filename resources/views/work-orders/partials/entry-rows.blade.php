@use('App\Support\Decimal')
{{-- Production entries; $canReverse adds the reversing form, $showStep the step column. --}}
<div class="relative overflow-x-auto">
    <table class="data-table">
        <thead>
            <tr>
                <th scope="col">Entry</th>
                @if ($showStep)
                    <th scope="col">Step</th>
                @endif
                <th scope="col">Time</th>
                <th scope="col">Operator and machine</th>
                <th scope="col" class="numeric">Accepted</th>
                <th scope="col" class="numeric">Rework</th>
                <th scope="col" class="numeric">Rejected</th>
                <th scope="col">Lot</th>
                <th scope="col">Remarks</th>
                @if ($canReverse)
                    <th scope="col" class="actions"><span class="sr-only">Actions</span></th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse ($entries as $entry)
                <tr>
                    <td>#{{ $entry->id }}</td>
                    @if ($showStep)
                        <td class="font-medium">{{ $entry->step->process_name }}</td>
                    @endif
                    <td class="whitespace-nowrap">{{ $entry->started_at->format('d M Y H:i') }}<p class="text-xs text-muted">to {{ $entry->ended_at->format('d M Y H:i') }}</p></td>
                    <td>{{ $entry->operator?->name ?? '–' }}<p class="text-xs text-muted">{{ $entry->machine?->label() ?? 'No machine' }}</p></td>
                    <td class="numeric">{{ Decimal::trim($entry->accepted_quantity) }}</td>
                    <td class="numeric">{{ Decimal::trim($entry->rework_quantity) }}</td>
                    <td class="numeric">{{ Decimal::trim($entry->rejected_quantity) }}</td>
                    <td class="whitespace-nowrap">{{ $entry->finishedLot?->lot_number ?? '–' }}</td>
                    <td class="min-w-40 text-xs">
                        @if ($entry->reverses_entry_id)
                            <p class="font-medium">Reverses entry #{{ $entry->reverses_entry_id }}</p>
                        @elseif ($entry->reversal)
                            <p class="font-medium text-danger">Reversed by entry #{{ $entry->reversal->id }}</p>
                        @endif
                        @if ($showStep && $entry->reworkStep)
                            <p>Rework to {{ $entry->reworkStep->process_name }}</p>
                        @endif
                        @if ($showStep && $entry->reworkLot)
                            <p>Rework of {{ $entry->reworkLot->lot_number }}</p>
                        @endif
                        @if ($entry->downtime_reason)
                            <p>Downtime: {{ $entry->downtime_reason }}</p>
                        @endif
                        <p class="whitespace-pre-line text-muted">{{ $entry->notes }}</p>
                    </td>
                    @if ($canReverse)
                        <td class="actions">
                            @if ($entry->reverses_entry_id === null && $entry->reversal === null)
                                <details @if ($errors->getBag('reverse-'.$entry->id)->any()) open @endif>
                                    <summary class="cursor-pointer text-right font-medium hover:text-accent">Reverse</summary>
                                    <form method="POST" action="{{ route('work-orders.entries.reverse', $entry) }}" class="flex w-48 flex-col gap-2 pt-2 text-left">
                                        @csrf
                                        <label for="reverse-{{ $entry->id }}" class="text-xs font-medium">Reason</label>
                                        <input class="field" id="reverse-{{ $entry->id }}" name="reason" maxlength="1000" required>
                                        <button class="btn">Reverse entry</button>
                                    </form>
                                </details>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="10" class="py-10 text-center text-muted">No progress recorded yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
