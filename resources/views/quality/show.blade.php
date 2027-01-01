@use('App\Support\Decimal')
<x-layouts.app :title="$inspection->number().' of '.$inspection->lot->lot_number">
    <x-page-header :subtitle="$inspection->workOrder->product->label()">
        @can('work_orders.view')
            <a href="{{ route('work-orders.lots.show', $inspection->lot) }}" class="btn">Lot traceability</a>
        @endcan
        @if ($inspection->isCompleted() && $inspection->lot->undecidedInspection === null)
            @can('quality.inspect')
                <a href="{{ route('quality.inspections.correct', $inspection) }}" class="btn">Correct this result</a>
            @endcan
        @endif
    </x-page-header>
    <x-form-errors />

    @if ($inspection->isAwaitingApproval())
        <x-panel title="Decision of the Quality Manager">
            <div class="flex flex-col gap-4 p-4">
                <p class="text-sm">A check failed, but the inspector wants to accept {{ Decimal::trim($inspection->accepted_quantity) }} pieces. They enter stock only after approval.</p>
                @can('quality.approve')
                    <form method="POST" action="{{ route('quality.inspections.decide', $inspection) }}" class="flex max-w-prose flex-col gap-4">
                        @csrf
                        <x-form-field label="Reason" name="reason">
                            <textarea class="field" id="reason" name="reason" rows="2" maxlength="1000" required>{{ old('reason') }}</textarea>
                        </x-form-field>
                        <div class="flex flex-wrap gap-2">
                            <button class="btn btn-primary" name="decision" value="approve">Approve acceptance</button>
                            <button class="btn" name="decision" value="refuse">Do not approve</button>
                        </div>
                    </form>
                @else
                    <p class="text-sm font-medium text-warning">Waiting for the Quality Manager.</p>
                @endcan
            </div>
        </x-panel>
    @endif

    <x-panel title="Inspection">
        <x-slot:actions><x-status-badge :status="$inspection->status" /></x-slot:actions>
        <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-3 xl:grid-cols-5">
            <div><dt class="text-muted">@term('Work order')</dt><dd class="pt-1">{{ $inspection->workOrder->number() }}</dd></div>
            <div><dt class="text-muted">Product</dt><dd class="pt-1">{{ $inspection->workOrder->product->label() }}</dd></div>
            <div><dt class="text-muted">Lot number</dt><dd class="pt-1 font-medium">{{ $inspection->lot->lot_number }}</dd></div>
            <div><dt class="text-muted">Inspection plan</dt><dd class="pt-1">{{ $inspection->plan?->label() ?? 'Recorded before plans were used' }}</dd></div>
            <div><dt class="text-muted">Inspector</dt><dd class="pt-1">{{ $inspection->inspector?->name ?? 'System' }}</dd></div>
            <div><dt class="text-muted">Inspected on</dt><dd class="pt-1">{{ $inspection->inspected_at?->format('d M Y H:i') }}</dd></div>
            <x-custom-values module="quality" :values="$inspection->custom_values" />
            @if ($inspection->decided_at)
                <div class="sm:col-span-2"><dt class="text-muted">{{ $inspection->status === \App\Enums\InspectionStatus::Refused ? 'Refused' : 'Approved' }} by</dt><dd class="pt-1">{{ $inspection->decider?->name ?? 'System' }}: <span class="whitespace-pre-line">{{ $inspection->decision_reason }}</span></dd></div>
            @endif
            @if ($inspection->corrected)
                <div class="sm:col-span-2"><dt class="text-muted">Corrects</dt><dd class="pt-1"><a href="{{ route('quality.inspections.show', $inspection->corrected) }}" class="font-medium text-accent hover:underline">{{ $inspection->corrected->number() }}</a>: <span class="whitespace-pre-line">{{ $inspection->correction_reason }}</span></dd></div>
            @endif
            @if ($inspection->correction)
                <div class="sm:col-span-2"><dt class="text-muted">Correction</dt><dd class="flex flex-wrap items-center gap-2 pt-1"><a href="{{ route('quality.inspections.show', $inspection->correction) }}" class="font-medium text-accent hover:underline">{{ $inspection->correction->number() }}</a> <x-status-badge :status="$inspection->correction->status" /></dd></div>
            @endif
        </dl>
        <dl class="grid grid-cols-2 gap-px border-t border-line bg-line sm:grid-cols-4">
            @foreach (['inspected_quantity' => 'Inspected', 'accepted_quantity' => 'Accepted', 'rework_quantity' => 'Rework', 'rejected_quantity' => 'Rejected'] as $column => $label)
                <div class="bg-surface px-4 py-3"><dt class="text-xs text-muted">{{ $label }}</dt><dd class="text-xl font-semibold tabular-nums">{{ Decimal::trim($inspection->{$column}) }}</dd></div>
            @endforeach
        </dl>
    </x-panel>

    <x-panel title="Checks">
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead><tr><th scope="col">Parameter</th><th scope="col">Type</th><th scope="col">Unit</th><th scope="col" class="numeric">Minimum</th><th scope="col" class="numeric">Maximum</th><th scope="col">Samples</th><th scope="col">Result</th></tr></thead>
                <tbody>
                    @forelse ($inspection->results->groupBy('line_number') as $samples)
                        @php($line = $samples->first())
                        <tr>
                            <td class="font-medium">{{ $line->parameter }}</td>
                            <td class="whitespace-nowrap">{{ $line->type->label() }}</td>
                            <td>{{ $line->unit ?? '–' }}</td>
                            <td class="numeric">{{ $line->isMeasured() ? Decimal::trim($line->minimum) : '–' }}</td>
                            <td class="numeric">{{ $line->isMeasured() ? Decimal::trim($line->maximum) : '–' }}</td>
                            <td class="min-w-48">
                                <span class="flex flex-wrap gap-x-3 gap-y-1 tabular-nums">
                                    @foreach ($samples as $sample)
                                        <span @class(['font-semibold text-danger' => ! $sample->passed])>{{ $sample->value() }}{{ $sample->passed ? '' : ' (fail)' }}</span>
                                    @endforeach
                                </span>
                            </td>
                            <td><x-quality.outcome :passed="$samples->every('passed')" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-10 text-center text-muted">No measurements were recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-panel>

    <x-panel title="Defects and evidence">
        <div class="flex flex-col gap-4 p-4 text-sm">
            @forelse ($inspection->defects as $row)
                <p><span class="font-semibold tabular-nums">{{ Decimal::trim($row->quantity) }}</span> × {{ $row->defect->label() }} ({{ $row->defect->process?->name ?? 'General' }}): {{ $row->reason }}</p>
            @empty
                <p class="text-muted">No pieces were rejected.</p>
            @endforelse
            @if ($inspection->reworkStep)
                <p>{{ Decimal::trim($inspection->rework_quantity) }} to rework at {{ $inspection->reworkStep->label() }}. They are inspected again afterwards.</p>
            @endif
            @if ($inspection->notes)
                <p class="whitespace-pre-line text-muted">{{ $inspection->notes }}</p>
            @endif
            @if ($inspection->photo_path)
                <a href="{{ route('quality.inspections.photo', $inspection) }}" target="_blank" rel="noopener" class="w-fit"><img src="{{ route('quality.inspections.photo', $inspection) }}" alt="Photo of {{ $inspection->number() }}" class="max-h-80 rounded-lg border border-line" loading="lazy"></a>
            @endif
        </div>
    </x-panel>

    <x-panel title="Finished goods stock">
        <div class="flex flex-col gap-2 p-4 text-sm">
            @forelse ($inspection->stockEntries as $entry)
                <p>{{ $entry->entry_date->format('d M Y') }}: {{ $entry->type->label() }}, <span class="font-semibold tabular-nums">{{ Decimal::trim($entry->quantity) }} {{ $entry->item->unit }}</span> in batch
                    @can('stock.view')
                        <a href="{{ route('stock.batches.show', $entry->batch) }}" class="font-medium text-accent hover:underline">{{ $entry->batch->batch_number }}</a>
                    @else
                        {{ $entry->batch->batch_number }}
                    @endcan
                </p>
            @empty
                <p class="text-muted">This inspection did not change stock.</p>
            @endforelse
        </div>
    </x-panel>
</x-layouts.app>
