@use('App\Support\Decimal')
<li>
    <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1 py-2 text-sm">
        <span class="font-medium">{{ $node['item']->label() }}</span>
        <span class="tabular-nums">{{ Decimal::trim($node['quantity']) }} {{ $node['unit'] }}</span>
        @if ($node['wastage_percent'] !== null)
            <span class="text-muted">Wastage {{ Decimal::trim($node['wastage_percent']) }}%</span>
        @endif
        @if ($node['routing_step'])
            <span class="text-muted">Step {{ $node['routing_step']->step_number }}, {{ $node['routing_step']->process_name }}</span>
        @endif
        @if (! $isRoot && $node['bom'])
            <a href="{{ route('boms.tree', $node['bom']) }}" class="font-medium text-accent hover:underline">@term('Open subassembly BOM')</a>
        @endif
    </div>
    @if ($node['children'])
        <ul class="ml-2 border-l border-line pl-6">
            @foreach ($node['children'] as $child)
                @include('boms.partials.tree-node', ['node' => $child, 'isRoot' => false])
            @endforeach
        </ul>
    @endif
</li>
