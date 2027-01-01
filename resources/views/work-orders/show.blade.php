@use('App\Support\Decimal')
<x-layouts.app :title="$order->number()">
    <x-page-header :subtitle="$order->product->label()">
        <a href="{{ route('work-orders.index') }}" class="btn">Back to list</a>
        @if ($order->isDraft())
            @can('work_orders.create')
                <a href="{{ route('work-orders.edit', $order) }}" class="btn">Edit</a>
            @endcan
        @else
            <a href="{{ route('work-orders.materials', $order) }}" class="btn">Material Issue</a>
            @if ($order->isOpenForProduction())
                <a href="{{ route('work-orders.progress', ['search' => $order->number()]) }}" class="btn btn-primary">Production Progress</a>
            @endif
        @endif
    </x-page-header>

    <x-form-errors />

    @unless ($order->isDraft())
        <nav aria-label="@term('Sections of this work order')" class="flex flex-wrap gap-2 text-sm">
            @foreach (['overview' => 'Overview', 'bom' => 'BOM snapshot', 'routing' => 'Routing', 'materials' => 'Materials', 'issues' => 'Issue history', 'progress' => 'Progress', 'lots' => 'Finished lots', 'quality' => 'Quality', 'history' => 'History'] as $anchor => $label)
                <a href="#{{ $anchor }}" class="rounded-full border border-line bg-surface px-3 py-1 font-medium hover:border-accent hover:text-accent">@term($label)</a>
            @endforeach
        </nav>
    @endunless

    <x-panel title="Overview" id="overview" class="scroll-mt-20">
        <x-slot:actions><x-status-badge :status="$order->status" /></x-slot:actions>
        <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-3 xl:grid-cols-5">
            <div><dt class="text-muted">Order type</dt><dd class="pt-1">{{ $order->order_type->label() }}</dd></div>
            <div><dt class="text-muted">Customer</dt><dd class="pt-1">{{ $order->customer_name ?? '–' }}</dd></div>
            <div><dt class="text-muted">Customer order</dt><dd class="pt-1">{{ $order->customer_order_number ?? '–' }}</dd></div>
            <div><dt class="text-muted">@term('BOM version')</dt><dd class="pt-1"><a href="{{ route('boms.show', $order->bom) }}" class="font-medium text-accent hover:underline">{{ $order->bom->number() }}</a></dd></div>
            <div><dt class="text-muted">Priority</dt><dd class="pt-1">{{ $order->priority->label() }}</dd></div>
            <div><dt class="text-muted">Order quantity</dt><dd class="pt-1">{{ Decimal::trim($order->order_quantity) }} {{ $order->unit }}</dd></div>
            <div><dt class="text-muted">Extra quantity</dt><dd class="pt-1">{{ Decimal::trim($order->extra_quantity) }} {{ $order->unit }}</dd></div>
            <div><dt class="text-muted">Planned quantity</dt><dd class="pt-1 font-semibold">{{ Decimal::trim($order->planned_quantity) }} {{ $order->unit }}</dd></div>
            <div><dt class="text-muted">Planned start</dt><dd class="pt-1">{{ $order->start_date->format('d M Y') }}</dd></div>
            <div><dt class="text-muted">Due date</dt><dd @class(['pt-1', 'font-medium text-danger' => $order->isLate()])>{{ $order->due_date->format('d M Y') }}{{ $order->isLate() ? ' (late)' : '' }}</dd></div>
            <x-custom-values module="work_order" :values="$order->custom_values" />
            @if ($order->shortage_reason)
                <div class="col-span-full"><dt class="text-muted">Released with a shortage</dt><dd class="max-w-prose pt-1 whitespace-pre-line">{{ $order->shortage_reason }}</dd></div>
            @endif
            @if ($order->notes)
                <div class="col-span-full"><dt class="text-muted">Notes</dt><dd class="max-w-prose pt-1 whitespace-pre-line">{{ $order->notes }}</dd></div>
            @endif
        </dl>
        @unless ($order->isDraft())
            <div class="border-t border-line p-4"><x-progress-bar :percent="$flow->percent()" label="Production progress" /></div>
            <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-b-xl border-t border-line bg-line sm:grid-cols-4">
                @foreach ([
                    'Finished in production' => $flow->finished(),
                    'Remaining in production' => $flow->remaining(),
                    'Rework recorded' => $flow->recordedRework(),
                    'Rejected in production' => $flow->rejectedInProduction(),
                    'Pending inspection' => $flow->pendingInspection(),
                    'Quality accepted' => $flow->inspected('accepted_quantity'),
                    'Quality rework' => $flow->inspected('rework_quantity'),
                    'Quality rejected' => $flow->inspected('rejected_quantity'),
                ] as $label => $quantity)
                    <div class="bg-surface px-4 py-3"><dt class="text-xs text-muted">{{ $label }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Decimal::trim($quantity) }}</dd></div>
                @endforeach
            </dl>
        @endunless
    </x-panel>

    @if ($preview !== null)
        @include('work-orders.partials.bom-preview', $preview)
        @can('work_orders.release')
            @if ($preview['problem'] === null)
                <x-panel title="Release">
                    <form method="POST" action="{{ route('work-orders.release', $order) }}" class="flex flex-col gap-4 p-4" data-confirm="Release {{ $order->number() }}? @term('Its BOM and routing are fixed from then on.')">
                        @csrf
                        <input type="hidden" name="bom_id" value="{{ $preview['bom']->id }}">
                        @if ($preview['isShort'])
                            <x-form-field label="Reason for releasing with a shortage" name="shortage_reason" class="max-w-prose">
                                <textarea class="field" id="shortage_reason" name="shortage_reason" rows="2" maxlength="1000" required>{{ old('shortage_reason') }}</textarea>
                            </x-form-field>
                        @endif
                        <div class="flex flex-wrap items-center gap-4">
                            <button class="btn btn-primary">@term('Release work order')</button>
                            <p class="text-sm text-muted">@term('Copies the BOM and routing into the order. Later BOM changes no longer affect it.')</p>
                        </div>
                    </form>
                </x-panel>
            @endif
        @endcan
    @endif

    @include('work-orders.partials.status-actions')

    @unless ($order->isDraft())
        <x-panel title="BOM snapshot" id="bom" class="scroll-mt-20">
            <x-slot:actions><span class="text-sm text-muted">Copy of {{ $order->bom->number() }}, made on release</span></x-slot:actions>
            <div class="relative overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th scope="col">Material</th><th scope="col" class="numeric">@term('BOM quantity')</th><th scope="col" class="numeric">Per</th><th scope="col" class="numeric">Wastage %</th><th scope="col">Used in step</th><th scope="col" class="numeric">Required</th></tr></thead>
                    <tbody>
                        @forelse ($order->materials as $material)
                            <tr>
                                <td>{{ $material->item->label() }}</td>
                                <td class="numeric">{{ Decimal::trim($material->quantity_per_base) }} {{ $material->unit }}</td>
                                <td class="numeric">{{ Decimal::trim($material->base_quantity) }} {{ $order->unit }}</td>
                                <td class="numeric">{{ Decimal::trim($material->wastage_percent) }}</td>
                                <td>{{ $order->steps->firstWhere('step_number', $material->step_number)?->process_name ?? 'Not assigned' }}</td>
                                <td class="numeric font-medium">{{ Decimal::trim($material->required_quantity) }} {{ $material->unit }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-10 text-center text-muted">The order was cancelled before its release.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-panel>

        <x-panel title="Routing steps" id="routing" class="scroll-mt-20">
            <div class="flex flex-col divide-y divide-line">
                @foreach ($order->steps as $step)
                    <div class="grid gap-4 p-4 text-sm lg:grid-cols-[2fr_1fr_3fr] lg:items-center">
                        <div>
                            <p class="font-medium">{{ $step->label() }}</p>
                            <p class="text-muted">{{ collect([$step->machine_group_name, $step->machine_type_name])->filter()->join(', ') ?: 'No machine group' }}</p>
                            <p class="text-xs text-muted">Setup {{ Decimal::trim($step->setup_minutes) }} min, run {{ Decimal::trim($step->run_minutes_per_piece) }} min per {{ $order->unit }}</p>
                        </div>
                        <div class="flex flex-col items-start gap-2">
                            <x-status-badge :status="$flow->stepStatus($step)" />
                            <x-progress-bar :percent="$flow->stepPercent($step)" label="Progress of {{ $step->process_name }}" class="w-full" />
                        </div>
                        @if (auth()->user()->can('work_orders.assign') && ! in_array($order->status, \App\Enums\WorkOrderStatus::FINISHED, true))
                            <form method="POST" action="{{ route('work-orders.steps.assign', $step) }}" class="grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                                @csrf
                                @method('PATCH')
                                <div class="flex min-w-0 flex-col gap-1">
                                    <label for="machine-{{ $step->id }}" class="text-xs font-medium">Machine</label>
                                    <select class="field" id="machine-{{ $step->id }}" name="machine_id">
                                        <option value="">Not assigned</option>
                                        @foreach ($machines->filter($step->accepts(...)) as $machine)
                                            <option value="{{ $machine->id }}" @selected($step->machine_id === $machine->id)>{{ $machine->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="flex min-w-0 flex-col gap-1">
                                    <label for="operator-{{ $step->id }}" class="text-xs font-medium">Operator</label>
                                    <select class="field" id="operator-{{ $step->id }}" name="operator_id">
                                        <option value="">Not assigned</option>
                                        @foreach ($operators as $operator)
                                            <option value="{{ $operator->id }}" @selected($step->operator_id === $operator->id)>{{ $operator->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <button class="btn">Assign</button>
                            </form>
                        @else
                            <p>{{ $step->operator?->name ?? 'No operator assigned' }}<span class="block text-muted">{{ $step->machine?->label() ?? 'No machine assigned' }}</span></p>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-panel>

        <x-panel title="Material requirements" id="materials" class="scroll-mt-20">
            <div class="relative overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th scope="col">Material</th><th scope="col">Unit</th><th scope="col" class="numeric">Required</th><th scope="col" class="numeric">Issued</th><th scope="col" class="numeric">Returned</th><th scope="col" class="numeric">Consumed</th><th scope="col" class="numeric">Issued, unused</th><th scope="col" class="numeric">Still to issue</th></tr></thead>
                    <tbody>
                        @foreach ($balances as $balance)
                            <tr>
                                <td>{{ $balance['item']->label() }}</td>
                                <td>{{ $balance['item']->unit }}</td>
                                @foreach (['required', 'issued', 'returned', 'consumed', 'unused', 'remaining'] as $key)
                                    <td class="numeric">{{ Decimal::trim($balance[$key]) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-panel>

        <x-panel title="Stock transactions of this order" id="issues" class="scroll-mt-20">
            @include('stock.partials.entry-table', ['entries' => $stockEntries, 'showMaterial' => true, 'showBatch' => true])
        </x-panel>

        <x-panel title="Production progress" id="progress" class="scroll-mt-20">
            @foreach ($order->productionEntries as $entry)
                <x-form-errors :bag="'reverse-'.$entry->id" />
            @endforeach
            @include('work-orders.partials.entry-rows', ['entries' => $order->productionEntries->reverse(), 'showStep' => true, 'canReverse' => $order->isOpenForProduction() && auth()->user()->can('work_orders.manage_progress')])
        </x-panel>

        <x-panel title="Finished lots" id="lots" class="scroll-mt-20">
            <div class="relative overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th scope="col">Lot</th><th scope="col" class="numeric">Produced</th><th scope="col">Raw material batches</th><th scope="col">Production date</th><th scope="col" class="numeric">Pending inspection</th><th scope="col" class="numeric">Accepted</th><th scope="col" class="numeric">Rework</th><th scope="col" class="numeric">Rejected</th></tr></thead>
                    <tbody>
                        @forelse ($order->lots->filter(fn ($lot) => bccomp($lot->quantity, '0', 6) > 0) as $lot)
                            <tr>
                                <td><a href="{{ route('work-orders.lots.show', $lot) }}" class="font-medium text-accent hover:underline">{{ $lot->lot_number }}</a></td>
                                <td class="numeric font-medium">{{ Decimal::trim($lot->quantity) }}</td>
                                <td>
                                    @foreach ($lot->materials->groupBy('material_batch_id') as $rows)
                                        <p class="whitespace-nowrap">{{ $rows->first()->batch->batch_number }}: {{ Decimal::trim($rows->reduce(fn ($sum, $row) => bcadd($sum, $row->quantity, 6), '0')) }} {{ $rows->first()->item->unit }}</p>
                                    @endforeach
                                </td>
                                <td class="whitespace-nowrap">{{ $lot->production_date->format('d M Y') }}</td>
                                <td class="numeric">{{ Decimal::trim($lot->pendingQuantity()) }}</td>
                                @foreach (['accepted_quantity', 'rework_quantity', 'rejected_quantity'] as $column)
                                    <td class="numeric">{{ Decimal::trim($lot->inspected($column)) }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="8" class="py-10 text-center text-muted">Lots appear when pieces pass the last step.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-panel>

        <x-panel title="Quality inspection" id="quality" class="scroll-mt-20">
            <x-slot:actions>
                <span class="text-sm text-muted">{{ match (true) {
                    bccomp($flow->pendingInspection(), '0', 6) > 0 => Decimal::trim($flow->pendingInspection()).' waiting for inspection',
                    $order->lots->flatMap->inspections->isEmpty() => 'Nothing to inspect yet',
                    default => 'All finished pieces are inspected',
                } }}</span>
            </x-slot:actions>
            @include('quality.partials.inspection-table', ['inspections' => $order->lots->flatMap(fn ($lot) => $lot->inspections->each(fn ($inspection) => $inspection->setRelation('lot', $lot)))->sortByDesc('id'), 'showOrder' => false])
        </x-panel>
    @endunless

    <x-panel title="Work order history" id="history" class="scroll-mt-20">
        @include('work-orders.partials.log-table', ['showOrder' => false])
    </x-panel>
</x-layouts.app>
