@use('App\Enums\LoadStatus')
@use('App\Support\Decimal')
@php($overloaded = $machines->flatMap(fn ($machine) => collect($loads[$machine->id])->filter(fn ($load) => $load['status'] === LoadStatus::Over)->map(fn ($load, $date) => "{$machine->label()} on ".\Carbon\Carbon::parse($date)->format('d M Y').": {$load['percentLabel']}")->values()))
<x-layouts.app title="Load View">
    <x-page-header subtitle="Required minutes ÷ available minutes × 100, for each machine and working day.">
        <a href="{{ route('planning.schedule', ['from' => $from->toDateString(), 'days' => $numberOfDays]) }}" class="btn">Schedule Board</a>
    </x-page-header>

    @include('planning.partials.period', ['route' => 'planning.load'])

    @if ($overloaded->isNotEmpty())
        <div role="alert" class="rounded-lg border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">
            <p class="font-semibold">Over capacity. The work does not fit in the working day:</p>
            <ul class="list-inside list-disc pt-1">
                @foreach ($overloaded as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <x-panel>
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col" class="md:sticky md:left-0">Machine</th>
                        @foreach ($days as $day)
                            <th scope="col">{{ $day->format('D d M') }}@if ($holiday = $calendar->holidays->get($day->toDateString()))<span class="block text-xs font-normal text-danger">{{ $holiday->name }}</span>@endif</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($machines as $machine)
                        <tr>
                            <th scope="row" class="min-w-40 align-top !whitespace-normal !text-ink md:sticky md:left-0 md:bg-surface">{{ $machine->name }}<span class="block text-xs font-normal text-muted">{{ $machine->code }}, {{ $machine->machineType->machineGroup->name }}</span></th>
                            @foreach ($days as $day)
                                @php($load = $loads[$machine->id][$day->toDateString()])
                                <td @class(['min-w-44', 'bg-danger/10' => $load['status'] === LoadStatus::Over])>
                                    @if ($load['available'] === 0 && $load['jobs'] === [])
                                        <span class="text-muted">Not available</span>
                                    @else
                                        <div class="flex flex-wrap items-center justify-between gap-1">
                                            <span @class(['text-lg font-semibold tabular-nums', 'text-danger' => $load['status'] === LoadStatus::Over])>{{ $load['percentLabel'] }}</span>
                                            <x-status-badge :status="$load['status']" />
                                        </div>
                                        <p class="pt-1 text-xs text-muted">Required {{ Decimal::trim($load['required']) }} of {{ $load['available'] }} min</p>
                                        @if ($load['jobs'] !== [])
                                            <ul class="flex flex-col gap-0.5 pt-1 text-xs">
                                                @foreach ($load['jobs'] as $job)
                                                    <li>{{ $job['slot']->step->workOrder->number() }} {{ $job['slot']->step->process_name }}: {{ Decimal::trim($job['minutes']) }} min{{ $job['isCarriedOver'] ? ' (carried over)' : '' }}</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($days) + 1 }}" class="py-10 text-center text-muted">No active machines. Add them in the Machine Master.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="border-t border-line px-4 py-3 text-xs text-muted">Below 80%: normal. 80% to 100%: high utilisation. Above 100%: over capacity. A job counts in full on the day it starts; what does not fit there is carried over to the next working day.</p>
    </x-panel>
</x-layouts.app>
