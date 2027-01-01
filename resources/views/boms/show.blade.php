@use('App\Support\Decimal')
@php($inspectedSteps = $bom->routingSteps->where('inspection_required', true))
<x-layouts.app :title="$bom->number()">
    <x-page-header :subtitle="$bom->product->label()">
        <a href="{{ route('boms.index') }}" class="btn">@term('Back to BOM List')</a>
        @can('boms.view_tree')
            <a href="{{ route('boms.tree', $bom) }}" class="btn">Tree</a>
        @endcan
        @if ($bom->isActive())
            @can('boms.calculate')
                <a href="{{ route('boms.calculator', ['bom_id' => $bom->id]) }}" class="btn">Material Calculator</a>
            @endcan
        @endif
        <button type="button" class="btn" data-print>@term('Print BOM')</button>
        @can('boms.create')
            <form method="POST" action="{{ route('boms.versions.store', $bom) }}">
                @csrf
                <button class="btn">Create new version</button>
            </form>
        @endcan
        @if ($bom->isDraft())
            @can('boms.update_draft')
                <a href="{{ route('boms.edit', $bom) }}" class="btn">@term('Edit BOM')</a>
            @elsecan('routing.manage')
                <a href="{{ route('boms.routing.edit', $bom) }}" class="btn">Edit routing</a>
            @endcan
            @can('boms.activate')
                @include('boms.partials.activate-form', ['bom' => $bom, 'buttonClass' => 'btn btn-primary'])
            @endcan
        @endif
    </x-page-header>

    @if ($errors->any())
        <div role="alert" class="rounded-lg border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">
            <p class="font-medium">@term('This BOM cannot be activated:')</p>
            <ul class="list-disc pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- The page title is in the application header, which is not printed. --}}
    <h1 class="hidden text-xl font-semibold print:block">@term('Bill of Materials') {{ $bom->number() }}</h1>

    <x-panel title="BOM header">
        <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-3 xl:grid-cols-5 print:grid-cols-5">
            <div><dt class="text-muted">@term('BOM number')</dt><dd class="pt-1 font-medium">{{ $bom->number() }}</dd></div>
            <div><dt class="text-muted">Product name</dt><dd class="pt-1 font-medium">{{ $bom->product->name }}</dd></div>
            <div><dt class="text-muted">Product code</dt><dd class="pt-1">{{ $bom->product->code }}</dd></div>
            <div><dt class="text-muted">Version</dt><dd class="pt-1">{{ $bom->version }}</dd></div>
            <div><dt class="text-muted">Status</dt><dd class="pt-1"><x-status-badge :status="$bom->status" /></dd></div>
            <div><dt class="text-muted">Base quantity</dt><dd class="pt-1">{{ Decimal::trim($bom->base_quantity) }}</dd></div>
            <div><dt class="text-muted">Unit</dt><dd class="pt-1">{{ $bom->unit }}</dd></div>
            <div><dt class="text-muted">Effective date</dt><dd class="pt-1">{{ $bom->effective_date->format('d M Y') }}</dd></div>
            <div><dt class="text-muted">Created by</dt><dd class="pt-1">{{ $bom->creator?->name ?? 'System' }}</dd></div>
            <x-custom-values module="bom" :values="$bom->custom_values" />
            @if ($bom->description)
                <div class="col-span-full"><dt class="text-muted">Description</dt><dd class="max-w-prose pt-1 whitespace-pre-line">{{ $bom->description }}</dd></div>
            @endif
        </dl>
    </x-panel>

    <x-panel title="BOM summary">
        <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-b-xl bg-line sm:grid-cols-3 xl:grid-cols-5 print:grid-cols-5">
            @foreach (['Total materials' => $bom->items->count(), 'Total routing steps' => $bom->routingSteps->count(), 'Steps with inspection' => $inspectedSteps->count(), 'BOM version' => $bom->version] as $label => $value)
                <div class="bg-surface px-4 py-3">
                    <dt class="text-xs text-muted">@term($label)</dt>
                    <dd class="text-lg font-semibold tabular-nums">{{ $value }}</dd>
                </div>
            @endforeach
            <div class="bg-surface px-4 py-3 max-sm:col-span-2 sm:max-xl:col-span-2 print:col-span-1">
                <dt class="text-xs text-muted">@term('BOM status')</dt>
                <dd class="pt-1"><x-status-badge :status="$bom->status" /></dd>
            </div>
        </dl>
    </x-panel>

    <x-panel title="Material lines">
        @if ($bom->items->isEmpty())
            <x-empty-state title="No materials" icon="layers">@term('This BOM has no material lines yet.')</x-empty-state>
        @else
            <div class="relative overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th scope="col">Material</th><th scope="col">Code</th><th scope="col" class="numeric">Quantity</th><th scope="col">Unit</th><th scope="col" class="numeric">Wastage</th><th scope="col">Used in step</th></tr></thead>
                    <tbody>
                        @foreach ($bom->items as $line)
                            <tr>
                                <td class="min-w-32 font-medium">{{ $line->item->name }}</td>
                                <td class="whitespace-nowrap">{{ $line->item->code }}</td>
                                <td class="numeric">{{ Decimal::trim($line->quantity) }}</td>
                                <td>{{ $line->unit }}</td>
                                <td class="numeric">{{ Decimal::trim($line->wastage_percent) }}%</td>
                                <td class="min-w-32">{{ $line->routingStep ? $line->routingStep->step_number.'. '.$line->routingStep->process_name : 'Not assigned' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-panel>

    <x-panel title="Routing steps">
        @if ($bom->routingSteps->isEmpty())
            <x-empty-state title="No routing steps" icon="network">@term('This BOM has no production steps yet.')</x-empty-state>
        @else
            <div class="relative overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th scope="col" class="numeric">Step</th><th scope="col">Process</th><th scope="col">Machine group</th><th scope="col">Machine type</th><th scope="col" class="numeric">Setup (min)</th><th scope="col" class="numeric">Run (min/piece)</th><th scope="col" class="numeric">Batch (min)</th><th scope="col">Inspection</th></tr></thead>
                    <tbody>
                        @foreach ($bom->routingSteps as $step)
                            <tr>
                                <td class="numeric">{{ $step->step_number }}</td>
                                <td class="min-w-32">
                                    <span class="font-medium">{{ $step->process_name }}</span>
                                    @if ($step->operation_description)
                                        <p class="max-w-prose text-xs whitespace-pre-line text-muted">{{ $step->operation_description }}</p>
                                    @endif
                                </td>
                                <td class="min-w-32">{{ $step->machineGroup->name }}</td>
                                <td class="min-w-32">
                                    @if ($step->machineType)
                                        {{ $step->machineType->name }}
                                    @else
                                        <span class="text-muted">Any compatible type</span>
                                    @endif
                                    @if ($step->machine)
                                        <p class="text-xs text-muted">Machine: {{ $step->machine->label() }}</p>
                                    @endif
                                </td>
                                <td class="numeric">{{ Decimal::trim($step->setup_minutes) }}</td>
                                <td class="numeric">{{ Decimal::trim($step->run_minutes_per_piece) }}</td>
                                <td class="numeric">{{ Decimal::trim($step->batch_minutes) }}</td>
                                <td>{{ $step->inspection_required ? 'Required' : 'Not required' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-panel>

    <x-panel title="Quality requirements">
        @if ($inspectedSteps->isEmpty())
            <x-empty-state title="No inspection required" icon="clipboard-check">@term('No routing step of this BOM is marked for inspection.')</x-empty-state>
        @else
            <div class="relative overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th scope="col" class="numeric">Step</th><th scope="col">Inspect after process</th><th scope="col">Inspection notes from the Process Master</th></tr></thead>
                    <tbody>
                        @foreach ($inspectedSteps as $step)
                            <tr>
                                <td class="numeric w-16">{{ $step->step_number }}</td>
                                <td class="min-w-32 font-medium">{{ $step->process_name }}</td>
                                <td class="min-w-48">
                                    @if ($step->process?->inspection_notes)
                                        <p class="max-w-prose whitespace-pre-line">{{ $step->process->inspection_notes }}</p>
                                    @else
                                        <span class="text-muted">No notes</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-panel>

    <x-panel title="Change history" class="print:hidden">
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead><tr><th scope="col">When</th><th scope="col">Who</th><th scope="col">Event</th><th scope="col">Description</th><th scope="col">From</th><th scope="col">To</th></tr></thead>
                <tbody>
                    @foreach ($changeLogs as $log)
                        <tr>
                            <td class="whitespace-nowrap">{{ $log->created_at->format('d M Y H:i') }}</td>
                            <td>{{ $log->user?->name ?? 'System' }}</td>
                            <td class="whitespace-nowrap">{{ $log->event_type->label() }}</td>
                            <td>{{ $log->description }}</td>
                            <td>{{ $log->old_value ?? '–' }}</td>
                            <td>{{ $log->new_value ?? '–' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($changeLogs->hasPages())
            <div class="border-t border-line p-4">{{ $changeLogs->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
