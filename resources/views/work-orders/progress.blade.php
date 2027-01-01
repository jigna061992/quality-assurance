@use('App\Support\Decimal')
<x-layouts.app title="Production Progress">
    <x-page-header :subtitle="$onlyOwn ? 'The production steps assigned to you.' : 'Steps of all released work orders, first due date first.'" />

    <form method="GET" action="{{ route('work-orders.progress') }}" class="flex flex-wrap items-end gap-4">
        <x-form-field label="Search" name="search" class="min-w-56 flex-1">
            <input class="field" id="search" type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="@term('Work order or product')">
        </x-form-field>
        <button class="btn">Search</button>
    </form>

    @forelse ($orders as $order)
        @php($flow = $flows[$order->id])
        <x-panel :title="$order->number().' · '.$order->product->name">
            <x-slot:actions><x-status-badge :status="$order->status" /></x-slot:actions>
            <p class="px-4 pt-4 text-sm text-muted">{{ Decimal::trim($order->planned_quantity) }} {{ $order->unit }} planned, due {{ $order->due_date->format('d M Y') }}</p>
            <ul class="grid gap-4 p-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($order->steps as $step)
                    @continue($onlyOwn && $step->operator_id !== auth()->id())
                    @php($previous = $flow->previous($step))
                    <li class="flex flex-col gap-3 rounded-lg border border-line p-4 text-sm">
                        <div class="flex items-start justify-between gap-2">
                            <p class="text-base font-semibold">{{ $step->label() }}</p>
                            <x-status-badge :status="$flow->stepStatus($step)" />
                        </div>
                        <x-progress-bar :percent="$flow->stepPercent($step)" label="Progress of {{ $step->process_name }}" />
                        <dl class="grid grid-cols-2 gap-2">
                            <div><dt class="text-xs text-muted">Can be entered now</dt><dd class="text-lg font-semibold tabular-nums">{{ Decimal::trim($flow->totalWaitingAt($step)) }}</dd></div>
                            <div><dt class="text-xs text-muted">Accepted here</dt><dd class="text-lg font-semibold tabular-nums">{{ Decimal::trim($flow->recorded($step, 'accepted')) }}</dd></div>
                            <div><dt class="text-xs text-muted">Previous step</dt><dd>{{ $previous === null ? 'First step' : $previous->process_name.': '.Decimal::trim($flow->recorded($previous, 'accepted')).' accepted' }}</dd></div>
                            <div><dt class="text-xs text-muted">Operator and machine</dt><dd>{{ $step->operator?->name ?? 'Not assigned' }}, {{ $step->machine?->code ?? 'no machine' }}</dd></div>
                        </dl>
                        @if ($step->canBeRecordedBy(auth()->user()))
                            <a href="{{ route('work-orders.progress.create', $step) }}" class="btn btn-primary mt-auto min-h-12 w-full justify-center text-base">Enter progress</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-panel>
    @empty
        <x-panel>
            <x-empty-state title="No work" icon="clipboard-list">@term($onlyOwn ? 'No open production step is assigned to you.' : 'No released work orders found.')</x-empty-state>
        </x-panel>
    @endforelse
    @if ($orders->hasPages())
        {{ $orders->links() }}
    @endif
</x-layouts.app>
