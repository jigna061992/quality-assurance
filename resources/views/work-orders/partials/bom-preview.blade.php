@use('App\Support\Decimal')
{{-- Active BOM of a draft. $problem, or $bom with $plannedQuantity, $lines and $availability (null without a quantity). --}}
@if ($problem !== null)
    <p role="alert" class="rounded-lg border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">{{ $problem }}</p>
@else
    @if ($availability !== null)
        <x-panel title="Material availability">
            <x-slot:actions><span class="text-sm text-muted">For {{ Decimal::trim($plannedQuantity) }} {{ $bom->unit }}</span></x-slot:actions>
            @if ($isShort)
                <p class="border-b border-warning/30 bg-warning/10 px-4 py-3 text-sm font-medium text-warning">Material is short. The order can only be released with a reason.</p>
            @endif
            <div class="relative overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th scope="col">Material</th><th scope="col">Unit</th><th scope="col" class="numeric">Required</th><th scope="col" class="numeric">Total in store</th><th scope="col" class="numeric">Accepted, usable</th><th scope="col" class="numeric">Shortage</th><th scope="col">Usable batches</th></tr></thead>
                    <tbody>
                        @foreach ($availability as $row)
                            <tr>
                                <td class="min-w-32">{{ $row['item']->label() }}</td>
                                <td>{{ $row['item']->unit }}</td>
                                <td class="numeric font-medium">{{ $row['required'] }}</td>
                                <td class="numeric">{{ Decimal::trim($row['on_hand']) }}</td>
                                <td class="numeric">{{ Decimal::trim($row['usable']) }}</td>
                                <td @class(['numeric', 'font-semibold text-danger' => $row['shortage'] !== '0'])>{{ $row['shortage'] }}</td>
                                <td class="min-w-40">
                                    @forelse ($row['batches'] as $batch)
                                        <p class="whitespace-nowrap">{{ $batch->batch_number }}: {{ Decimal::trim($batch->available_quantity) }}{{ $batch->expiry_date ? ', expires '.$batch->expiry_date->format('d M Y') : '' }}</p>
                                    @empty
                                        <span class="text-muted">None</span>
                                    @endforelse
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-panel>
    @endif

    <x-panel :title="'Materials of '.$bom->number()">
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead><tr><th scope="col">Material</th><th scope="col" class="numeric">Per {{ Decimal::trim($bom->base_quantity) }} {{ $bom->unit }}</th><th scope="col" class="numeric">Wastage %</th><th scope="col">Used in step</th><th scope="col" class="numeric">Required</th></tr></thead>
                <tbody>
                    @foreach ($bom->items as $index => $line)
                        <tr>
                            <td>{{ $line->item->label() }}</td>
                            <td class="numeric">{{ Decimal::trim($line->quantity) }} {{ $line->unit }}</td>
                            <td class="numeric">{{ Decimal::trim($line->wastage_percent) }}</td>
                            <td>{{ $line->routingStep?->process_name ?? 'Not assigned' }}</td>
                            <td class="numeric font-medium">{{ $lines === null ? '–' : $lines[$index]['required_quantity'].' '.$line->unit }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-panel>

    <x-panel title="Routing steps">
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead><tr><th scope="col">Step</th><th scope="col">Process</th><th scope="col">Machine group</th><th scope="col">Machine type</th><th scope="col" class="numeric">Setup (min)</th><th scope="col" class="numeric">Run (min/{{ $bom->unit }})</th></tr></thead>
                <tbody>
                    @foreach ($bom->routingSteps as $step)
                        <tr>
                            <td>{{ $step->step_number }}</td>
                            <td class="font-medium">{{ $step->process_name }}</td>
                            <td>{{ $step->machineGroup?->name ?? '–' }}</td>
                            <td>{{ $step->machineType?->name ?? 'Any' }}</td>
                            <td class="numeric">{{ Decimal::trim($step->setup_minutes) }}</td>
                            <td class="numeric">{{ Decimal::trim($step->run_minutes_per_piece) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-panel>
@endif
