@use('App\Enums\MachineAvailability')
@php($totalMachines = array_sum($machineCounts))
<x-panel title="Production Planning">
    <x-figure-list :figures="[
        'Active machines' => $totalMachines,
        'Machines in use today' => $planning['in_use'],
        'Available machines' => $machineCounts['available'],
        'Machine load today' => $planning['load'],
        'Overloaded machines today' => $planning['overloaded'],
        'Late work orders' => $workOrders['late'] ?? null,
    ]" />
    @if ($totalMachines === 0)
        <p class="border-t border-line px-4 py-3 text-sm text-muted">No machines are registered yet.@can('machines.manage') <a href="{{ route('machines.create') }}" class="font-medium text-accent hover:underline">Add a machine</a>@endcan</p>
    @else
        <ul class="flex flex-col gap-3 border-t border-line p-4">
            @foreach (MachineAvailability::cases() as $availability)
                <li class="flex flex-col gap-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <x-status-badge :status="$availability" />
                        <span class="text-sm font-semibold tabular-nums">{{ $machineCounts[$availability->value] }}</span>
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                        <div @class(['h-full', 'bg-success' => $availability === MachineAvailability::Available, 'bg-warning' => $availability === MachineAvailability::Maintenance, 'bg-danger' => $availability === MachineAvailability::Unavailable]) style="width: {{ round($machineCounts[$availability->value] / $totalMachines * 100, 2) }}%"></div>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-panel>
