@use('App\Support\Decimal')
<x-layouts.app title="Material Requests">
    <x-page-header subtitle="Requests to replenish material. Stock changes only when the material is received.">
        @can('material_requests.create')
            <a href="{{ route('material-requests.create') }}" class="btn btn-primary">Create Material Request</a>
        @endcan
    </x-page-header>

    <x-panel>
        <form method="GET" action="{{ route('material-requests.index') }}" class="grid gap-4 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_auto] xl:items-end">
            <x-form-field label="Search" name="search">
                <input class="field" id="search" type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="Material code or name">
            </x-form-field>
            <x-form-field label="Status" name="request_status">
                <select class="field" id="request_status" name="request_status">
                    <option value="">All</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected(request('request_status') === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <div class="flex gap-2">
                <button class="btn">Filter</button>
                @if (request()->hasAny(['search', 'request_status']))
                    <a href="{{ route('material-requests.index') }}" class="btn border-transparent">Clear</a>
                @endif
            </div>
        </form>
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead><tr><th scope="col">Request</th><th scope="col">Material</th><th scope="col" class="numeric">Required</th><th scope="col" class="numeric">Shortage</th><th scope="col">Unit</th><th scope="col">Needed by</th><th scope="col">@term('BOM')</th><th scope="col">Requested by</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @forelse ($materialRequests as $materialRequest)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('material-requests.show', $materialRequest) }}" class="font-medium text-accent hover:underline">{{ $materialRequest->number() }}</a></td>
                            <td class="min-w-32">{{ $materialRequest->item->label() }}</td>
                            <td class="numeric">{{ Decimal::trim($materialRequest->required_quantity) }}</td>
                            <td class="numeric">{{ Decimal::trim($materialRequest->shortage_quantity) }}</td>
                            <td>{{ $materialRequest->item->unit }}</td>
                            <td class="whitespace-nowrap">{{ $materialRequest->required_date->format('d M Y') }}</td>
                            <td class="whitespace-nowrap">{{ $materialRequest->bom?->number() ?? '–' }}</td>
                            <td>{{ $materialRequest->requester?->name ?? 'System' }}</td>
                            <td><x-status-badge :status="$materialRequest->status" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-10 text-center text-muted">No material requests found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($materialRequests->hasPages())
            <div class="border-t border-line p-4">{{ $materialRequests->links() }}</div>
        @endif
    </x-panel>
</x-layouts.app>
