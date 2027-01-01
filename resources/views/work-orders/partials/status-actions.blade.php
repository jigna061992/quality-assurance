@use('App\Enums\WorkOrderStatus')
{{-- Status buttons the user may use, with what still has to happen first. --}}
@php
    $actions = collect($nextStatuses)->reject(fn ($status) => $status === WorkOrderStatus::Released && $order->isDraft() || $status === WorkOrderStatus::InProgress && $order->status === WorkOrderStatus::Released)
        ->filter(fn ($status) => auth()->user()->can(in_array($status, [WorkOrderStatus::Completed, WorkOrderStatus::Closed], true) ? 'work_orders.close' : 'work_orders.release'));
@endphp
@if ($actions->isNotEmpty())
    <x-panel title="Change status">
        <div class="grid items-start gap-6 p-4 md:grid-cols-2">
            @foreach ($actions as $status)
                <form method="POST" action="{{ route('work-orders.status', $order) }}" class="flex flex-col gap-3" data-confirm="{{ $order->number() }}: change the status to {{ $status->label() }}?">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="{{ $status->value }}">
                    @if ($blockers[$status->value] !== [])
                        <p class="text-sm font-medium">{{ $status->label() }} is not possible yet:</p>
                        <ul class="list-disc pl-5 text-sm text-muted">
                            @foreach ($blockers[$status->value] as $blocker)
                                <li>{{ $blocker }}</li>
                            @endforeach
                        </ul>
                    @else
                        @if ($status->needsReason())
                            <div class="flex flex-col gap-1">
                                <label for="reason-{{ $status->value }}" class="text-sm font-medium">{{ $status === WorkOrderStatus::Cancelled ? 'Cancellation reason' : 'Hold reason' }}</label>
                                <textarea class="field" id="reason-{{ $status->value }}" name="reason" rows="2" maxlength="1000" required></textarea>
                            </div>
                        @endif
                        <div><button @class(['btn', 'btn-primary' => in_array($status, [WorkOrderStatus::Completed, WorkOrderStatus::Closed], true) || $order->status === WorkOrderStatus::OnHold && ! $status->needsReason()])>@term(match (true) {
                            $order->status === WorkOrderStatus::OnHold && ! $status->needsReason() => 'Resume ('.$status->label().')',
                            $status === WorkOrderStatus::OnHold => 'Put on hold',
                            $status === WorkOrderStatus::Cancelled => 'Cancel work order',
                            $status === WorkOrderStatus::Completed => 'Mark as completed',
                            default => 'Close work order',
                        })</button></div>
                    @endif
                </form>
            @endforeach
        </div>
    </x-panel>
@endif
