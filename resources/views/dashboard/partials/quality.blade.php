<x-panel title="Quality Control">
    <x-figure-list :figures="[
        'Total inspections' => $quality['count'],
        'Lots pending inspection' => $quality['pending'],
        'Accepted quantity' => $quality['accepted'],
        'Rework quantity' => $quality['rework'],
        'Rejected quantity' => $quality['rejected'],
        'Rejection percentage' => $quality['rejection_percent'] === null ? null : $quality['rejection_percent'].'%',
    ]" />
    <div class="flex flex-col gap-2 border-t border-line p-4">
        @if ($quality['inspected'] === '0')
            <div class="h-2 rounded-full border border-dashed border-field" aria-hidden="true"></div>
            <p class="text-xs text-muted">The split between accepted, rework and rejected will show here after the first inspection.</p>
        @else
            <div class="flex h-2 gap-0.5 overflow-hidden rounded-full" aria-hidden="true">
                @foreach (['accepted' => 'bg-success', 'rework' => 'bg-warning', 'rejected' => 'bg-danger'] as $key => $colour)
                    <div class="{{ $colour }}" style="width: {{ round((float) $quality[$key] / (float) $quality['inspected'] * 100, 2) }}%"></div>
                @endforeach
            </div>
            <p class="text-xs text-muted">Accepted, rework and rejected share of all inspected pieces.</p>
        @endif
    </div>
</x-panel>
