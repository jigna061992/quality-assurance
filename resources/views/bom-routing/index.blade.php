<x-layouts.app title="BOM Routing">
    <x-page-header subtitle="Production steps of every BOM, in order. Open a BOM for machines and times." />
    <x-panel>
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead><tr><th scope="col">@term('BOM')</th><th scope="col">Product</th><th scope="col">Status</th><th scope="col">Routing</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($boms as $bom)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('boms.show', $bom) }}" class="font-medium text-accent hover:underline">{{ $bom->number() }}</a></td>
                            <td class="min-w-32">{{ $bom->product->name }}</td>
                            <td><x-status-badge :status="$bom->status" /></td>
                            <td class="min-w-72">
                                @if ($bom->routingSteps->isEmpty())
                                    <span class="text-muted">No routing steps</span>
                                @else
                                    <ol class="flex flex-wrap items-center gap-x-1.5 gap-y-2">
                                        @foreach ($bom->routingSteps as $step)
                                            <li class="flex items-center gap-1.5">
                                                @unless ($loop->first)<x-icon name="chevron-right" size="size-3.5" class="text-muted" />@endunless
                                                <span class="rounded-md bg-slate-100 px-2 py-0.5"><span class="text-xs text-muted tabular-nums">{{ $step->step_number }}</span> {{ $step->process_name }}</span>
                                            </li>
                                        @endforeach
                                    </ol>
                                @endif
                            </td>
                            <td class="text-right whitespace-nowrap">
                                @if ($bom->isDraft())
                                    @can('boms.update_draft')
                                        <a href="{{ route('boms.edit', $bom) }}" class="font-medium hover:text-accent">Edit routing</a>
                                    @elsecan('routing.manage')
                                        <a href="{{ route('boms.routing.edit', $bom) }}" class="font-medium hover:text-accent">Edit routing</a>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-10 text-center text-muted">@term('No BOM has been created yet.')</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($boms->hasPages())
            <div class="border-t border-line p-4">{{ $boms->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
