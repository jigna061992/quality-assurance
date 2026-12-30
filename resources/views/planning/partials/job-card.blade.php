@use('App\Support\Decimal')
<div class="flex h-full items-stretch overflow-hidden rounded-lg border border-line bg-surface text-sm">
    <button type="button" class="flex min-w-0 flex-1 cursor-pointer flex-col items-start gap-0.5 p-3 text-left select-none hover:bg-canvas focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent" data-job="{{ json_encode(\App\Http\Resources\ScheduleJob::of($job)) }}">
        <span class="font-semibold">{{ $job['order']->number() }} · {{ $job['step']->label() }}</span>
        <span class="text-xs text-muted">{{ $job['order']->product->label() }}, {{ Decimal::trim($job['order']->planned_quantity) }} {{ $job['order']->unit }}</span>
        <span class="text-xs">{{ $job['step']->machine_group_name }}, {{ Decimal::trim($job['required']) }} min, due {{ $job['order']->due_date->format('d M Y') }}</span>
        @if ($job['slot'] !== null)
            <span class="pt-1 text-xs font-medium text-danger">{{ $job['slot']->machine->label() }}, was {{ $job['slot']->start_at->format('d M H:i') }} to {{ $job['slot']->end_at->format('d M H:i') }}</span>
            <span class="text-xs text-danger">{{ $job['slot']->affected_reason }}</span>
        @endif
        @if ($job['machineIds'] === [])
            <span class="pt-1 text-xs font-medium text-warning">No available machine: add a {{ $job['step']->machine_type_name ?? $job['step']->machine_group_name }} in the Machine Master.</span>
        @endif
    </button>
    @if ($canEdit)
        {{-- On a touch screen only the grip drags, so that the list still scrolls. --}}
        <span class="flex w-8 shrink-0 cursor-grab touch-none items-center justify-center border-l border-line bg-canvas text-muted" data-grip aria-hidden="true">⠿</span>
    @endif
</div>
