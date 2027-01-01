@use('App\Support\Decimal')
@php($reworkLots = $flow->reworkLotsAt($step))
@php($previous = $flow->previous($step))
<x-layouts.app :title="$step->process_name.' for '.$order->number()">
    <x-page-header :subtitle="$order->product->label()">
        <a href="{{ route('work-orders.progress') }}" class="btn">All steps</a>
    </x-page-header>

    <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-line bg-line sm:grid-cols-4">
        @foreach ([
            'Planned' => Decimal::trim($order->planned_quantity),
            $previous === null ? 'Previous step' : "Accepted by {$previous->process_name}" => $previous === null ? 'None' : Decimal::trim($flow->recorded($previous, 'accepted')),
            'Accepted here' => Decimal::trim($flow->recorded($step, 'accepted')),
            'Can be entered now' => Decimal::trim($flow->totalWaitingAt($step)),
        ] as $label => $value)
            <div class="bg-surface px-4 py-3"><dt class="text-xs text-muted">{{ $label }}</dt><dd class="text-xl font-semibold tabular-nums">{{ $value }}</dd></div>
        @endforeach
    </dl>

    @if (! $order->isOpenForProduction())
        <p class="rounded-lg border border-warning/30 bg-warning/10 px-4 py-3 text-sm text-warning">@term('Progress cannot be recorded while the work order is') {{ $order->status->label() }}.</p>
    @elseif (bccomp($flow->totalWaitingAt($step), '0', 6) <= 0)
        <p class="rounded-lg border border-line bg-surface px-4 py-3 text-sm">{{ $flow->stepPercent($step) === 100 ? 'This step is completed.' : 'No pieces wait at this step. The previous step has to accept pieces first.' }}</p>
    @else
        <form method="POST" action="{{ route('work-orders.progress.store', $step) }}" class="flex max-w-4xl flex-col gap-6">
            @csrf
            <x-submission-key />
            <x-panel title="New entry">
                <div class="grid gap-4 p-4 sm:grid-cols-3">
                    @if ($reworkLots->isNotEmpty())
                        <x-form-field label="Pieces" name="rework_lot_id" class="sm:col-span-3">
                            <select class="field" id="rework_lot_id" name="rework_lot_id">
                                <option value="">New production: {{ Decimal::trim($flow->waitingAt($step)) }}</option>
                                @foreach ($reworkLots as $row)
                                    <option value="{{ $row['lot']->id }}" @selected(old('rework_lot_id', bccomp($flow->waitingAt($step), '0', 6) > 0 ? null : $reworkLots->first()['lot']->id) == $row['lot']->id)>Rework of {{ $row['lot']->lot_number }} from inspection: {{ Decimal::trim($row['quantity']) }}</option>
                                @endforeach
                            </select>
                        </x-form-field>
                    @endif
                    @foreach (['accepted_quantity' => 'Accepted', 'rework_quantity' => 'Rework', 'rejected_quantity' => 'Rejected'] as $name => $label)
                        <x-form-field :label="$label" :name="$name">
                            <input class="field h-14 text-2xl font-semibold tabular-nums" id="{{ $name }}" name="{{ $name }}" value="{{ old($name) }}" inputmode="decimal" autocomplete="off" placeholder="0">
                        </x-form-field>
                    @endforeach
                    <x-form-field label="Rework goes to" name="rework_step_id" hint="Only when there is a rework quantity." class="sm:col-span-3">
                        <select class="field" id="rework_step_id" name="rework_step_id">
                            @foreach ($order->steps->where('step_number', '<=', $step->step_number)->reverse() as $target)
                                <option value="{{ $target->id }}" @selected(old('rework_step_id') == $target->id)>{{ $target->label() }}</option>
                            @endforeach
                        </select>
                    </x-form-field>
                </div>
                <div class="grid gap-4 border-t border-line p-4 sm:grid-cols-2">
                    <x-form-field label="Start" name="started_at">
                        <input class="field" id="started_at" type="datetime-local" name="started_at" value="{{ old('started_at') }}" required data-local-now>
                    </x-form-field>
                    <x-form-field label="End" name="ended_at">
                        <input class="field" id="ended_at" type="datetime-local" name="ended_at" value="{{ old('ended_at') }}" required data-local-now>
                    </x-form-field>
                    <x-form-field label="Machine" name="machine_id" :hint="$machines->isEmpty() ? 'No active machine is registered for this step.' : null">
                        <select class="field" id="machine_id" name="machine_id">
                            <option value="">None</option>
                            @foreach ($machines as $machine)
                                <option value="{{ $machine->id }}" @selected(old('machine_id', $step->machine_id) == $machine->id)>{{ $machine->label() }}</option>
                            @endforeach
                        </select>
                    </x-form-field>
                    @if ($operators === null)
                        <div class="flex flex-col gap-1"><span class="text-sm font-medium">Operator</span><p class="py-2">{{ auth()->user()->name }}</p></div>
                    @else
                        <x-form-field label="Operator" name="operator_id">
                            <select class="field" id="operator_id" name="operator_id" required>
                                <option value="">Select</option>
                                @foreach ($operators as $operator)
                                    <option value="{{ $operator->id }}" @selected(old('operator_id', $step->operator_id) == $operator->id)>{{ $operator->name }}</option>
                                @endforeach
                            </select>
                        </x-form-field>
                    @endif
                    <x-form-field label="Machine downtime reason (optional)" name="downtime_reason">
                        <input class="field" id="downtime_reason" name="downtime_reason" value="{{ old('downtime_reason') }}" maxlength="255">
                    </x-form-field>
                    <x-form-field label="Notes (optional)" name="notes">
                        <input class="field" id="notes" name="notes" value="{{ old('notes') }}" maxlength="1000">
                    </x-form-field>
                </div>
            </x-panel>
            <button class="btn btn-primary min-h-14 justify-center text-lg">Save progress</button>
        </form>
    @endif

    <x-panel title="Latest entries of this step">
        @include('work-orders.partials.entry-rows', ['showStep' => false, 'canReverse' => false])
    </x-panel>
</x-layouts.app>
