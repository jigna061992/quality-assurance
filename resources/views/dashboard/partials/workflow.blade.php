@php
    // A null count means that the stage has no records to count yet.
    $stages = [
        ['BOM Created', 'network', $bomCounts === null ? null : array_sum($bomCounts)],
        ['Work Order Released', 'clipboard-list', $workOrders['released'] ?? null],
        ['Production In Progress', 'activity', $workOrders['in_progress'] ?? null],
        ['Quality Inspection', 'clipboard-check', $quality['pending'] ?? null],
        ['Accepted Goods', 'shield-check', $quality['accepted'] ?? null],
        ['Added to Stock', 'package', $quality['accepted'] ?? null],
    ];
@endphp
<x-panel title="Production Workflow">
    <ol class="flex flex-col gap-2 p-4 xl:flex-row xl:items-stretch">
        @foreach ($stages as [$label, $icon, $count])
            <li @class(['flex flex-1 items-center gap-3 rounded-lg border p-3 xl:flex-col xl:justify-center xl:text-center', 'border-accent/40 bg-accent/5' => $count !== null, 'border-dashed border-line' => $count === null])>
                <x-icon :name="$icon" :class="$count !== null ? 'text-accent' : 'text-slate-400'" />
                <span class="flex-1 text-sm font-medium xl:flex-none">@term($label)</span>
                <span @class(['text-xl font-semibold' => $count !== null, 'text-xs text-muted' => $count === null])>{{ $count ?? 'No data yet' }}</span>
            </li>
            @unless ($loop->last)
                <li class="self-center" aria-hidden="true"><x-icon name="chevron-right" size="size-4" class="rotate-90 text-slate-400 xl:rotate-0" /></li>
            @endunless
        @endforeach
    </ol>
</x-panel>
