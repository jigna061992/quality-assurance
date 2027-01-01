<x-layouts.app title="Inspection operations">
    <x-page-header subtitle="Routing steps of active BOMs that require inspection." />
    <x-panel>
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead><tr><th scope="col">@term('BOM')</th><th scope="col">Product</th><th scope="col" class="numeric">Step</th><th scope="col">Process</th><th scope="col">Machine</th><th scope="col">Description</th></tr></thead>
                <tbody>
                    @forelse ($steps as $step)
                        <tr>
                            <td class="whitespace-nowrap">
                                @can('boms.view')
                                    <a href="{{ route('boms.show', $step->bom) }}" class="font-medium text-accent hover:underline">{{ $step->bom->number() }}</a>
                                @else
                                    {{ $step->bom->number() }}
                                @endcan
                            </td>
                            <td>{{ $step->bom->product->name }}</td>
                            <td class="numeric">{{ $step->step_number }}</td>
                            <td>{{ $step->process_name }}</td>
                            <td>@include('boms.partials.step-machine')</td>
                            <td>{{ $step->operation_description ?? '–' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-muted">@term('No active BOM has a step that requires inspection.')</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($steps->hasPages())
            <div class="border-t border-line p-4">{{ $steps->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
