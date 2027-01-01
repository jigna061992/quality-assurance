@use('App\Support\Decimal')
@use('App\Enums\MaterialRequestStatus')
@php($unit = $materialRequest->item->unit)
<x-layouts.app :title="$materialRequest->number()">
    <x-page-header :subtitle="$materialRequest->item->label()">
        <a href="{{ route('material-requests.index') }}" class="btn">Back to requests</a>
        @foreach ($allowedStatuses as $status)
            <form method="POST" action="{{ route('material-requests.status', $materialRequest) }}" data-confirm="{{ $materialRequest->number() }}: change the status to {{ $status->label() }}?">
                @csrf
                @method('PATCH')
                <button class="btn" name="status" value="{{ $status->value }}">{{ match ($status) { MaterialRequestStatus::Pending => 'Submit', MaterialRequestStatus::Approved => 'Approve', MaterialRequestStatus::Rejected => 'Reject', MaterialRequestStatus::Ordered => 'Mark as ordered', default => 'Cancel request' } }}</button>
            </form>
        @endforeach
        @can('stock.manage')
            @if (in_array($materialRequest->status, MaterialRequestStatus::OPEN_FOR_RECEIPT, true))
                <a href="{{ route('stock.receive', ['material_request_id' => $materialRequest->id]) }}" class="btn btn-primary">Receive Stock</a>
            @endif
        @endcan
    </x-page-header>

    @error('status')
        <p role="alert" class="rounded-lg border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">{{ $message }}</p>
    @enderror

    <x-panel title="Request">
        <x-slot:actions><x-status-badge :status="$materialRequest->status" /></x-slot:actions>
        <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-3 xl:grid-cols-4">
            <div><dt class="text-muted">Material</dt><dd class="pt-1 font-medium">{{ $materialRequest->item->label() }}</dd></div>
            <div><dt class="text-muted">Required quantity</dt><dd class="pt-1">{{ Decimal::trim($materialRequest->required_quantity) }} {{ $unit }}</dd></div>
            <div><dt class="text-muted">Accepted stock when requested</dt><dd class="pt-1">{{ Decimal::trim($materialRequest->accepted_stock) }} {{ $unit }}</dd></div>
            <div><dt class="text-muted">Shortage</dt><dd class="pt-1 font-semibold">{{ Decimal::trim($materialRequest->shortage_quantity) }} {{ $unit }}</dd></div>
            <div><dt class="text-muted">Required date</dt><dd class="pt-1">{{ $materialRequest->required_date->format('d M Y') }}</dd></div>
            <div><dt class="text-muted">@term('Related BOM')</dt><dd class="pt-1">
                @if ($materialRequest->bom && auth()->user()->can('boms.view'))
                    <a href="{{ route('boms.show', $materialRequest->bom) }}" class="font-medium text-accent hover:underline">{{ $materialRequest->bom->number() }}</a>
                @else
                    {{ $materialRequest->bom?->number() ?? '–' }}
                @endif
            </dd></div>
            <div><dt class="text-muted">Requested by</dt><dd class="pt-1">{{ $materialRequest->requester?->name ?? 'System' }}</dd></div>
            <div><dt class="text-muted">Requested on</dt><dd class="pt-1">{{ $materialRequest->created_at->format('d M Y H:i') }}</dd></div>
            <div class="col-span-full"><dt class="text-muted">Reason</dt><dd class="max-w-prose pt-1 whitespace-pre-line">{{ $materialRequest->reason }}</dd></div>
        </dl>
    </x-panel>

    <x-panel title="Deliveries">
        @if ($materialRequest->batches->isEmpty())
            <x-empty-state title="Nothing received yet" icon="package">Deliveries appear here when the store receives stock for this request.</x-empty-state>
        @else
            <ul class="divide-y divide-line text-sm">
                @foreach ($materialRequest->batches as $batch)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3">
                        <a href="{{ route('stock.batches.show', $batch) }}" class="font-medium text-accent hover:underline">{{ $batch->batch_number }}</a>
                        <span class="flex-1">{{ Decimal::trim($batch->received_quantity) }} {{ $unit }} on {{ $batch->received_date->format('d M Y') }}</span>
                        <x-status-badge :status="$batch->currentStatus()" />
                    </li>
                @endforeach
            </ul>
        @endif
    </x-panel>
</x-layouts.app>
