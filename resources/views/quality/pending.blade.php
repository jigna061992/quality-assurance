@use('App\Support\Decimal')
<x-layouts.app title="Pending Inspections">
    <x-page-header subtitle="Finished lots waiting for final inspection, oldest first. Only accepted pieces enter stock." />

    @if ($undecided->isNotEmpty())
        <x-panel title="Waiting for the Quality Manager">
            <div class="relative overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th scope="col">Inspection</th><th scope="col">@term('Work order')</th><th scope="col">Lot</th><th scope="col">Product</th><th scope="col" class="numeric">Inspected</th><th scope="col" class="numeric">To accept</th><th scope="col">Inspector</th><th scope="col" class="actions"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($undecided as $inspection)
                            <tr>
                                <td class="whitespace-nowrap"><a href="{{ route('quality.inspections.show', $inspection) }}" class="font-medium text-accent hover:underline">{{ $inspection->number() }}</a><p class="text-xs text-muted">{{ $inspection->corrects_inspection_id ? 'Correction' : $inspection->inspected_at->format('d M Y H:i') }}</p></td>
                                <td class="whitespace-nowrap">{{ $inspection->workOrder->number() }}</td>
                                <td>{{ $inspection->lot->lot_number }}</td>
                                <td>{{ $inspection->workOrder->product->label() }}</td>
                                <td class="numeric">{{ Decimal::trim($inspection->inspected_quantity) }}</td>
                                <td class="numeric font-semibold">{{ Decimal::trim($inspection->accepted_quantity) }}</td>
                                <td>{{ $inspection->inspector?->name ?? 'System' }}</td>
                                <td class="actions"><a href="{{ route('quality.inspections.show', $inspection) }}" class="btn">{{ auth()->user()->can('quality.approve') ? 'Decide' : 'Open' }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-panel>
    @endif

    <x-panel title="Finished lots to inspect">
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead><tr><th scope="col">@term('Work order')</th><th scope="col">Lot</th><th scope="col">Product</th><th scope="col">Production completed</th><th scope="col" class="numeric">Produced</th><th scope="col" class="numeric">To inspect</th><th scope="col">Inspection plan</th><th scope="col">Status</th><th scope="col" class="actions"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($lots as $lot)
                        @php($plan = $plans->get($lot->item_id))
                        <tr>
                            <td class="whitespace-nowrap">{{ $lot->workOrder->number() }}</td>
                            <td class="whitespace-nowrap"><a href="{{ route('work-orders.lots.show', $lot) }}" class="font-medium text-accent hover:underline">{{ $lot->lot_number }}</a></td>
                            <td>{{ $lot->workOrder->product->label() }}</td>
                            <td class="whitespace-nowrap">{{ $lot->productionEntries->max('ended_at')?->format('d M Y H:i') }}</td>
                            <td class="numeric">{{ Decimal::trim($lot->quantity) }}</td>
                            <td class="numeric font-semibold">{{ Decimal::trim($lot->pendingQuantity()) }}</td>
                            <td>
                                @if ($plan)
                                    {{ $plan->label() }}
                                @else
                                    <span class="font-medium text-danger">No active plan</span>
                                    @can('quality.manage_plans')
                                        <a href="{{ route('quality.inspection-plans.create') }}" class="block text-accent hover:underline">Create one</a>
                                    @endcan
                                @endif
                            </td>
                            <td><x-status-badge :status="$lot->inspectionStatus()" /></td>
                            <td class="actions">
                                @if ($lot->undecidedInspection === null)
                                    @can('quality.inspect')
                                        <a href="{{ route('quality.inspect', $lot) }}" class="btn btn-primary">Inspect</a>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-10 text-center text-muted">No lots wait for inspection.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($lots->hasPages())
            <div class="border-t border-line p-4">{{ $lots->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
