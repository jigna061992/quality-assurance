<x-layouts.app title="Material calculator">
    <x-page-header subtitle="Direct materials and production time for a planned production quantity." />

    <x-panel>
        <form method="GET" action="{{ route('boms.calculator') }}" class="grid gap-4 p-4 sm:grid-cols-2 xl:grid-cols-[2fr_2fr_1fr_auto] xl:items-start" data-calculator>
            <x-form-field label="Product" name="product">
                <select class="field" id="product" data-calculator-product>
                    <option value="">Select a product</option>
                    @foreach ($activeBoms as $activeBom)
                        <option value="{{ $activeBom->id }}" @selected($selectedBom?->is($activeBom))>{{ $activeBom->product->label() }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <x-form-field label="Active BOM" name="bom_id">
                <select class="field" id="bom_id" name="bom_id" required data-calculator-bom @error('bom_id') aria-invalid="true" @enderror>
                    <option value="">@term('Select an active BOM')</option>
                    @foreach ($activeBoms as $activeBom)
                        <option value="{{ $activeBom->id }}" @selected($selectedBom?->is($activeBom))>{{ $activeBom->number() }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <x-form-field label="Planned quantity" name="planned_quantity">
                <input class="field" id="planned_quantity" name="planned_quantity" inputmode="decimal" required value="{{ old('planned_quantity', request('planned_quantity')) }}" @error('planned_quantity') aria-invalid="true" @enderror>
            </x-form-field>
            <button class="btn btn-primary xl:mt-6">Calculate</button>
        </form>
        @if ($activeBoms->isEmpty())
            <p class="px-4 pb-4 text-sm text-muted">@term('No product has an active BOM yet. Activate a draft BOM first.')</p>
        @endif
    </x-panel>

    @if ($result)
        <x-panel :title="'Requirements for '.$result['planned_quantity'].' '.$result['unit'].' of '.$selectedBom->product->label()">
            <div class="relative overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">Material</th>
                            <th scope="col">Used in step</th>
                            <th scope="col" class="numeric">Quantity per {{ \App\Support\Decimal::trim($selectedBom->base_quantity) }} {{ $selectedBom->unit }}</th>
                            <th scope="col" class="numeric">Net</th>
                            <th scope="col" class="numeric">Wastage</th>
                            <th scope="col" class="numeric">Required</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($result['lines'] as $line)
                            <tr>
                                <td>{{ $line['code'] }} – {{ $line['name'] }}</td>
                                <td>{{ $line['process_name'] ?? '–' }}</td>
                                <td class="numeric">{{ $line['quantity_per_base'] }} {{ $line['unit'] }}</td>
                                <td class="numeric">{{ $line['net_quantity'] }} {{ $line['unit'] }}</td>
                                <td class="numeric">{{ $line['wastage_quantity'] }} {{ $line['unit'] }} ({{ $line['wastage_percent'] }}%)</td>
                                <td class="numeric font-semibold">{{ $line['required_quantity'] }} {{ $line['unit'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-panel>

        <x-panel title="Total by material">
            <div class="relative overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th scope="col">Material</th><th scope="col" class="numeric">Total required</th></tr></thead>
                    <tbody>
                        @foreach ($result['totals'] as $total)
                            <tr>
                                <td>{{ $total['code'] }} – {{ $total['name'] }}</td>
                                <td class="numeric font-semibold">{{ $total['required_quantity'] }} {{ $total['unit'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-panel>

        <x-panel title="Production time">
            <x-slot:actions>
                <span class="text-sm">Total <strong>{{ $productionTime['totals']['duration'] }}</strong> if the steps run one after another</span>
            </x-slot:actions>
            <div class="relative overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col" class="numeric">Step</th>
                            <th scope="col">Process</th>
                            <th scope="col" class="numeric">Setup (min)</th>
                            <th scope="col" class="numeric">Run (min)</th>
                            <th scope="col" class="numeric">Batch (min)</th>
                            <th scope="col" class="numeric">Total (min)</th>
                            <th scope="col" class="numeric">Duration</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($productionTime['steps'] as $step)
                            <tr>
                                <td class="numeric">{{ $step['step_number'] }}</td>
                                <td>{{ $step['process_name'] }}</td>
                                <td class="numeric">{{ $step['setup_minutes'] }}</td>
                                <td class="numeric">{{ $step['run_minutes'] }}</td>
                                <td class="numeric">{{ $step['batch_minutes'] }}</td>
                                <td class="numeric">{{ $step['total_minutes'] }}</td>
                                <td class="numeric">{{ $step['duration'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-muted">@term('This BOM has no routing steps.')</td></tr>
                        @endforelse
                    </tbody>
                    @if ($productionTime['steps'])
                        <tfoot class="font-semibold">
                            <tr>
                                <td colspan="2">Total</td>
                                @foreach (['setup_minutes', 'run_minutes', 'batch_minutes', 'total_minutes', 'duration'] as $key)
                                    <td class="numeric">{{ $productionTime['totals'][$key] }}</td>
                                @endforeach
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </x-panel>
    @endif
</x-layouts.app>
