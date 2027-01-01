@use('App\Support\Decimal')
@use('App\Services\RejectionReportService')
<x-layouts.app title="Rejection Report">
    <x-page-header subtitle="Rejected pieces of completed final inspections. Rejection % = rejected ÷ inspected × 100.">
        <button type="button" class="btn" data-print>Print</button>
    </x-page-header>

    <x-panel>
        <form method="GET" action="{{ route('quality.rejection-reports') }}" class="grid gap-4 p-4 sm:grid-cols-2 xl:grid-cols-5 xl:items-end">
            <x-form-field label="From" name="date_from"><input class="field" id="date_from" type="date" name="date_from" value="{{ request('date_from') }}"></x-form-field>
            <x-form-field label="To" name="date_to"><input class="field" id="date_to" type="date" name="date_to" value="{{ request('date_to') }}"></x-form-field>
            @foreach ([
                'product_id' => ['Product', $products->mapWithKeys(fn ($item) => [$item->id => $item->label()])],
                'work_order_id' => ['Work order', $orders->mapWithKeys(fn ($order) => [$order->id => $order->number()])],
                'process' => ['Process', $processes->mapWithKeys(fn ($process) => [$process->id => $process->name])->prepend('General (no process)', 'general')],
                'machine_id' => ['Machine', $machines->mapWithKeys(fn ($machine) => [$machine->id => $machine->label()])],
                'defect_id' => ['Defect', $defects->mapWithKeys(fn ($defect) => [$defect->id => $defect->label()])],
            ] as $name => [$label, $options])
                <x-form-field :$label :$name>
                    <select class="field" id="{{ $name }}" name="{{ $name }}">
                        <option value="">All</option>
                        @foreach ($options as $value => $text)
                            <option value="{{ $value }}" @selected((string) request($name) === (string) $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </x-form-field>
            @endforeach
            <x-form-field label="Lot" name="lot"><input class="field" id="lot" name="lot" value="{{ request('lot') }}" maxlength="20" placeholder="FG-A"></x-form-field>
            <x-form-field label="Search" name="search"><input class="field" id="search" type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="Order, customer or product"></x-form-field>
            <div class="flex gap-2">
                <button class="btn btn-primary">Filter</button>
                @if ($isFiltered)
                    <a href="{{ route('quality.rejection-reports') }}" class="btn border-transparent">Clear</a>
                @endif
            </div>
        </form>
    </x-panel>

    <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-line bg-line sm:grid-cols-5">
        @foreach (['Inspected' => $totals['inspected'], 'Accepted' => $totals['accepted'], 'Rework' => $totals['rework'], 'Rejected' => $totals['rejected'], 'Rejection' => $totals['percent'] === null ? '–' : $totals['percent'].'%'] as $label => $figure)
            <div @class(['bg-surface px-4 py-3', 'col-span-2 sm:col-span-1' => $loop->last])><dt class="text-sm text-muted">{{ $label }}</dt><dd @class(['text-2xl font-semibold tabular-nums', 'text-danger' => $loop->iteration > 3])>{{ $figure }}</dd></div>
        @endforeach
    </dl>
    @if (request()->anyFilled(['process', 'machine_id', 'defect_id']))
        <p class="text-sm text-muted">Process, machine and defect narrow the rejected pieces. Inspected still counts every piece that could have had the defect, so the four quantities need not add up.</p>
    @endif

    <x-panel title="Rejected pieces by defect">
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead><tr><th scope="col">Defect</th><th scope="col">Related process</th><th scope="col" class="numeric">Rejected</th><th scope="col" class="numeric">% of inspected</th></tr></thead>
                <tbody>
                    @forelse ($byDefect as $row)
                        <tr>
                            <td>{{ $row->defect->label() }}</td>
                            <td>{{ $row->defect->process?->name ?? 'General' }}</td>
                            <td class="numeric font-semibold">{{ Decimal::trim(bcadd((string) $row->rejected, '0', 6)) }}</td>
                            <td class="numeric">{{ RejectionReportService::percent((string) $row->rejected, $totals['inspected']) }}%</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-10 text-center text-muted">No rejections found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-panel>

    <x-panel title="Inspections">
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead><tr><th scope="col">Inspection</th><th scope="col">@term('Work order')</th><th scope="col">Lot</th><th scope="col" class="numeric">Inspected</th><th scope="col" class="numeric">Accepted</th><th scope="col" class="numeric">Rework</th><th scope="col" class="numeric">Rejected</th><th scope="col" class="numeric">%</th><th scope="col">Defect</th><th scope="col">Process</th><th scope="col">Machine</th></tr></thead>
                <tbody>
                    @forelse ($inspections as $inspection)
                        @foreach ($inspection->defects->isEmpty() ? [null] : $inspection->defects as $row)
                            <tr>
                                @if ($loop->first)
                                    @php($span = $loop->count)
                                    <td rowspan="{{ $span }}" class="whitespace-nowrap"><a href="{{ route('quality.inspections.show', $inspection) }}" class="font-medium text-accent hover:underline">{{ $inspection->number() }}</a><p class="text-xs text-muted">{{ $inspection->inspected_at->format('d M Y H:i') }}</p></td>
                                    <td rowspan="{{ $span }}" class="min-w-32">{{ $inspection->workOrder->number() }}<p class="text-xs text-muted">{{ $inspection->workOrder->product->label() }}</p></td>
                                    <td rowspan="{{ $span }}" class="whitespace-nowrap">{{ $inspection->lot->lot_number }}</td>
                                    @foreach (['inspected_quantity', 'accepted_quantity', 'rework_quantity', 'rejected_quantity'] as $column)
                                        <td rowspan="{{ $span }}" class="numeric">{{ Decimal::trim($inspection->{$column}) }}</td>
                                    @endforeach
                                    <td rowspan="{{ $span }}" class="numeric font-semibold">{{ RejectionReportService::percent($inspection->rejected_quantity, $inspection->inspected_quantity) }}%</td>
                                @endif
                                <td class="min-w-48">@if ($row)<span class="tabular-nums">{{ Decimal::trim($row->quantity) }}</span> × {{ $row->defect->name }}<p class="text-xs text-muted">{{ $row->reason }}</p>@else – @endif</td>
                                <td>{{ $row === null ? '–' : ($row->defect->process?->name ?? 'General') }}</td>
                                <td>{{ $row === null ? '–' : (implode(', ', $row->machines) ?: 'Not recorded') }}</td>
                            </tr>
                        @endforeach
                    @empty
                        <tr><td colspan="11" class="py-10 text-center text-muted">No inspections found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($inspections->hasPages())
            <div class="border-t border-line p-4">{{ $inspections->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
