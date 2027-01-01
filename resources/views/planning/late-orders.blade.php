@use('App\Services\Planning\LateOrderService')
@use('App\Support\Decimal')
<x-layouts.app title="Late List">
    <x-page-header subtitle="Open work orders that are late, will finish late, or are due within {{ LateOrderService::WARNING_DAYS }} days." />

    <x-panel>
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead><tr><th scope="col">@term('Work order')</th><th scope="col">Product</th><th scope="col" class="numeric">Planned</th><th scope="col">Due date</th><th scope="col">Scheduled completion</th><th scope="col" class="numeric">Delay (days)</th><th scope="col">Order status</th><th scope="col">Warning</th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('work-orders.show', $row['order']) }}" class="font-medium text-accent hover:underline">{{ $row['order']->number() }}</a></td>
                            <td class="min-w-32">{{ $row['order']->product->label() }}</td>
                            <td class="numeric">{{ Decimal::trim($row['order']->planned_quantity) }}</td>
                            <td class="whitespace-nowrap">{{ $row['order']->due_date->format('d M Y') }}</td>
                            <td class="whitespace-nowrap">{{ $row['completion']?->format('d M Y H:i') ?? 'Not scheduled' }}</td>
                            <td @class(['numeric', 'font-semibold text-danger' => $row['delayDays'] > 0])>{{ $row['delayDays'] }}</td>
                            <td><x-status-badge :status="$row['order']->status" /></td>
                            <td class="min-w-64"><x-status-badge :status="$row['status']" /><p class="pt-1 text-xs text-muted">{{ implode(' ', $row['reasons']) }}</p></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-10 text-center text-muted">@term('No work order is late or due soon.')</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-panel>
</x-layouts.app>
