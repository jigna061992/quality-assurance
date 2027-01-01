@use('App\Support\Decimal')
@php($today = today()->toDateString())
@php($mayMove = auth()->user()->can('work_orders.issue_material'))
<x-layouts.app :title="'Material Issue '.$order->number()">
    <x-page-header :subtitle="$order->product->label().', '.Decimal::trim($order->planned_quantity).' '.$order->unit.' planned'">
        <a href="{{ route('work-orders.show', $order) }}" class="btn">@term('Work order details')</a>
    </x-page-header>

    @if ($order->isDraft())
        <p class="rounded-lg border border-warning/30 bg-warning/10 px-4 py-3 text-sm text-warning">@term('Release the work order before issuing material.')</p>
    @endif

    @foreach ($rows as $row)
        @php($item = $row['item'])
        <x-panel :title="$item->label()">
            <x-slot:actions><x-status-badge :status="$order->status" /></x-slot:actions>
            <dl class="grid grid-cols-2 gap-px border-b border-line bg-line sm:grid-cols-4 lg:grid-cols-7">
                @foreach (['Required' => $row['required'], 'Available in store' => $item->stock_usable, 'Already issued' => $row['issued'], 'Consumed' => $row['consumed'], 'Returned' => $row['returned'], 'Issued, unused' => $row['unused'], 'Still to issue' => $row['remaining']] as $label => $quantity)
                    <div class="bg-surface last:col-span-2 lg:last:col-span-1 px-4 py-3"><dt class="text-xs text-muted">{{ $label }}</dt><dd class="font-semibold tabular-nums">{{ Decimal::trim($quantity) }} <span class="text-xs font-normal text-muted">{{ $item->unit }}</span></dd></div>
                @endforeach
            </dl>

            @if ($canIssue && $mayMove && bccomp($row['remaining'], '0', 6) > 0)
                @if (! $item->isActive())
                    <p class="p-4 text-sm text-warning">This material is deactivated, so it cannot be issued.</p>
                @elseif ($item->batches->isEmpty())
                    <p class="p-4 text-sm text-muted">The store has no accepted, unexpired stock of this material.</p>
                @else
                    <form method="POST" action="{{ route('work-orders.materials.issue', [$order, $item]) }}" class="flex flex-col gap-4 border-b border-line p-4">
                        @csrf
                        <x-submission-key :bag="'issue-'.$item->id" />
                        <x-form-errors :bag="'issue-'.$item->id" />
                        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            @foreach ($item->batches as $batch)
                                <div class="flex flex-col gap-1">
                                    <label for="batch-{{ $batch->id }}" class="text-sm font-medium">Batch {{ $batch->batch_number }}</label>
                                    <input class="field" id="batch-{{ $batch->id }}" name="quantities[{{ $batch->id }}]" inputmode="decimal" autocomplete="off" value="{{ $errors->getBag('issue-'.$item->id)->any() ? old("quantities.{$batch->id}") : $row['suggested'][$batch->id] }}">
                                    <p class="text-xs text-muted">{{ Decimal::trim($batch->available_quantity) }} {{ $item->unit }} available{{ $batch->expiry_date ? ', expires '.$batch->expiry_date->format('d M Y') : '' }}</p>
                                </div>
                            @endforeach
                            <div class="flex flex-col gap-1">
                                <label for="date-{{ $item->id }}" class="text-sm font-medium">Date</label>
                                <input class="field" id="date-{{ $item->id }}" type="date" name="entry_date" value="{{ $today }}" max="{{ $today }}" required>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-4">
                            <button class="btn btn-primary">Issue material</button>
                            <p class="text-sm text-muted">The first expiring batch is suggested first. Batches are used in production in the order of issue.</p>
                        </div>
                    </form>
                @endif
            @endif

            @if ($row['batches']->isNotEmpty())
                <div class="relative overflow-x-auto">
                    <table class="data-table">
                        <thead><tr><th scope="col">Issued batch</th><th scope="col" class="numeric">Issued</th><th scope="col" class="numeric">Consumed</th><th scope="col" class="numeric">Returned</th><th scope="col" class="numeric">Unused</th><th scope="col">Return to store</th></tr></thead>
                        <tbody>
                            @foreach ($row['batches'] as $balance)
                                <tr>
                                    <td class="font-medium">{{ $balance['batch']->batch_number }}</td>
                                    @foreach (['issued', 'consumed', 'returned', 'unused'] as $key)
                                        <td class="numeric">{{ Decimal::trim($balance[$key]) }}</td>
                                    @endforeach
                                    <td class="min-w-72">
                                        @if ($canReturn && $mayMove && bccomp($balance['unused'], '0', 6) > 0)
                                            <form method="POST" action="{{ route('work-orders.materials.return', [$order, $balance['batch']]) }}" class="flex flex-col gap-2">
                                                @csrf
                                                <x-submission-key :bag="'return-'.$balance['batch']->id" />
                                                <x-form-errors :bag="'return-'.$balance['batch']->id" />
                                                <input type="hidden" name="entry_date" value="{{ $today }}">
                                                <div class="flex items-center gap-2">
                                                    <input class="field" name="quantity" inputmode="decimal" autocomplete="off" required aria-label="Quantity of batch {{ $balance['batch']->batch_number }} to return" placeholder="Up to {{ Decimal::trim($balance['unused']) }}">
                                                    <button class="btn">Return</button>
                                                </div>
                                            </form>
                                        @else
                                            –
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-panel>
    @endforeach
</x-layouts.app>
