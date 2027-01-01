@use('App\Support\Decimal')
<x-layouts.app title="Schedule Board">
    <x-page-header :subtitle="$canEdit ? 'Drag a step onto a machine and time, or click it to enter them.' : 'Which step runs on which machine, and when.'">
        <a href="{{ route('planning.load', ['from' => $from->toDateString(), 'days' => $numberOfDays]) }}" class="btn">Load View</a>
        <a href="{{ route('planning.late-orders') }}" class="btn">Late List</a>
    </x-page-header>

    @include('planning.partials.period', ['route' => 'planning.schedule'])

    <div class="flex flex-col gap-6" data-schedule data-editable="{{ $canEdit ? '1' : '' }}" data-csrf="{{ csrf_token() }}">
        {{-- The script replaces the content of this element after each change. --}}
        <div class="flex flex-col gap-6" data-schedule-content>
            @unless ($calendar->hasShifts())
                <p role="alert" class="rounded-lg border border-warning/30 bg-warning/10 px-4 py-3 text-sm text-warning">No active shift is defined, so nothing can be scheduled. <a href="{{ route('planning.calendar') }}" class="font-medium underline">Open the Production Calendar</a></p>
            @endunless

            @if ($affected->isNotEmpty())
                <x-panel title="Maintenance Affected" class="border-danger/40">
                    <x-slot:actions><span class="text-sm text-danger">{{ trans_choice(':count job|:count jobs', $affected->count()) }} to schedule again</span></x-slot:actions>
                    <ul class="grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-4">
                        @foreach ($affected as $job)
                            <li>@include('planning.partials.job-card', ['job' => $job])</li>
                        @endforeach
                    </ul>
                </x-panel>
            @endif

            <x-panel title="Unscheduled steps">
                <x-slot:actions><span class="text-sm text-muted">@term('Steps of released work orders')</span></x-slot:actions>
                @if ($unscheduled->isEmpty())
                    <p class="px-4 py-6 text-center text-sm text-muted">@term('No released work order has an unscheduled step.')</p>
                @else
                    <ul class="grid max-h-80 gap-3 overflow-y-auto p-4 sm:grid-cols-2 xl:grid-cols-4">
                        @foreach ($unscheduled as $job)
                            <li>@include('planning.partials.job-card', ['job' => $job])</li>
                        @endforeach
                    </ul>
                @endif
            </x-panel>

            <x-panel title="Schedule">
                <x-slot:actions>
                    <ul class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted">
                        <li class="flex items-center gap-1.5"><span class="size-3 rounded-sm bg-accent"></span>Scheduled</li>
                        <li class="flex items-center gap-1.5"><span class="size-3 rounded-sm bg-danger"></span>Ends after due date</li>
                        <li class="flex items-center gap-1.5"><span class="size-3 rounded-sm bg-warning"></span>Needs attention</li>
                        <li class="flex items-center gap-1.5"><span class="size-3 rounded-sm bg-slate-500"></span>Completed</li>
                        <li class="flex items-center gap-1.5"><span class="size-3 rounded-sm border border-line bg-slate-200"></span>No work</li>
                    </ul>
                </x-slot:actions>
                @if ($lanes->isEmpty())
                    <x-empty-state title="No active machines" icon="factory">Add your machines in the Machine Master first.</x-empty-state>
                @else
                    <div class="overflow-x-auto" data-scroller>
                        <div class="w-max" data-axis data-first-minute="{{ $axis['firstHour'] * 60 }}" data-pixels-per-minute="{{ $axis['pixelsPerHour'] / 60 }}" data-day-width="{{ $axis['dayWidth'] }}" data-days="{{ json_encode(array_map(fn ($day) => $day->toDateString(), $axis['days'])) }}">
                            <div class="flex border-b border-line bg-canvas text-xs text-muted">
                                <div class="sticky left-0 z-20 flex w-32 shrink-0 items-end border-r border-line bg-canvas px-3 py-2 font-medium sm:w-44">Machine</div>
                                @foreach ($axis['days'] as $day)
                                    @php($holiday = $calendar->holidays->get($day->toDateString()))
                                    <div class="shrink-0 border-r border-line" style="width: {{ $axis['dayWidth'] }}px">
                                        <p @class(['truncate px-2 pt-2 font-semibold', 'text-danger' => $holiday, 'text-ink' => ! $holiday])>{{ $day->format('D d M') }}{{ $holiday ? ': '.$holiday->name : '' }}</p>
                                        @php($step = $axis['pixelsPerHour'] >= 50 ? 1 : ($axis['lastHour'] - $axis['firstHour'] > 12 ? 4 : 2))
                                        <div class="flex pb-1 tabular-nums">
                                            @for ($hour = $axis['firstHour']; $hour < $axis['lastHour']; $hour += $step)
                                                <span class="shrink-0 overflow-hidden pl-1" style="width: {{ min($step, $axis['lastHour'] - $hour) * $axis['pixelsPerHour'] }}px">{{ sprintf('%02d:00', $hour) }}</span>
                                            @endfor
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            @foreach ($lanes as $lane)
                                <div class="flex border-b border-line last:border-b-0" data-lane-row>
                                    <div class="sticky left-0 z-20 flex w-32 shrink-0 flex-col justify-center border-r border-line bg-surface px-3 py-2 text-sm sm:w-44">
                                        <p class="leading-tight font-medium">{{ $lane['machine']->name }}</p>
                                        <p class="text-xs text-muted">{{ $lane['machine']->code }}, {{ $lane['machine']->machineType->machineGroup->name }}</p>
                                        @if (! $lane['machine']->isActive())
                                            <p class="text-xs font-medium text-danger">Inactive</p>
                                        @elseif ($lane['machine']->availability->value !== 'available')
                                            <p class="text-xs font-medium text-danger">{{ $lane['machine']->availability->label() }}</p>
                                        @endif
                                    </div>
                                    <div class="relative h-20 bg-slate-200" style="width: {{ count($axis['days']) * $axis['dayWidth'] }}px" data-lane="{{ $lane['machine']->id }}" data-machine-label="{{ $lane['machine']->label() }}">
                                        @foreach ($lane['open'] as $bar)
                                            <div class="absolute inset-y-0 bg-surface" style="left: {{ $bar['left'] }}px; width: {{ $bar['width'] }}px"></div>
                                        @endforeach
                                        @foreach ($axis['days'] as $day)
                                            <div class="absolute inset-y-0 w-px bg-slate-300" style="left: {{ ($loop->iteration) * $axis['dayWidth'] - 1 }}px"></div>
                                        @endforeach
                                        @foreach ($lane['blocks'] as $bar)
                                            <div class="absolute inset-y-0 overflow-hidden border-x border-danger/40 bg-danger/15 px-1 pt-0.5 text-xs text-danger" style="left: {{ $bar['left'] }}px; width: {{ $bar['width'] }}px" title="Unavailable: {{ $bar['label'] }}">{{ $bar['label'] }}</div>
                                        @endforeach
                                        @foreach ($lane['jobs'] as $row)
                                            @php($job = $row['job'])
                                            @foreach ($row['bars'] as $bar)
                                                <button type="button" @class([
                                                    'absolute inset-y-2 flex cursor-pointer flex-col items-start overflow-hidden rounded-md px-1.5 py-1 text-left text-xs leading-tight text-white select-none focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ink',
                                                    'bg-slate-500' => $job['isDone'],
                                                    'bg-danger' => ! $job['isDone'] && $job['isLate'],
                                                    'bg-warning' => ! $job['isDone'] && ! $job['isLate'] && ($job['waitsFor'] || ! $job['isOpen']),
                                                    'bg-accent' => ! $job['isDone'] && ! $job['isLate'] && ! $job['waitsFor'] && $job['isOpen'],
                                                ]) style="left: {{ $bar['left'] }}px; width: {{ max($bar['width'], 6) }}px" title="{{ $job['order']->number() }} {{ $job['step']->process_name }}, {{ $job['slot']->start_at->format('d M H:i') }} to {{ $job['slot']->end_at->format('d M H:i') }}" data-job="{{ json_encode(\App\Http\Resources\ScheduleJob::of($job)) }}" @if ($loop->first) data-first-bar @endif>
                                                    <span class="w-full truncate font-semibold">{{ $job['order']->number() }}</span>
                                                    <span class="w-full truncate">{{ $job['step']->process_name }}</span>
                                                    <span class="w-full truncate">{{ Decimal::trim($job['order']->planned_quantity) }} {{ $job['order']->unit }}</span>
                                                    @if ($canEdit && $loop->last && $job['isOpen'])
                                                        <span class="absolute inset-y-0 right-0 w-2 cursor-ew-resize border-r-2 border-white/60" data-resize></span>
                                                    @endif
                                                </button>
                                            @endforeach
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </x-panel>

            <x-panel title="Scheduled jobs">
                <div class="relative overflow-x-auto">
                    <table class="data-table">
                        <thead><tr><th scope="col">@term('Work order')</th><th scope="col">Routing step</th><th scope="col">Machine</th><th scope="col" class="numeric">Planned</th><th scope="col" class="numeric">Setup (min)</th><th scope="col" class="numeric">Run (min/piece)</th><th scope="col">Start</th><th scope="col">End</th><th scope="col">Due date</th><th scope="col">Status</th></tr></thead>
                        <tbody>
                            @forelse ($scheduled as $job)
                                <tr>
                                    <td class="min-w-32"><button type="button" class="cursor-pointer font-medium text-accent hover:underline" data-job="{{ json_encode(\App\Http\Resources\ScheduleJob::of($job)) }}" data-no-drag>{{ $job['order']->number() }}</button><p class="text-xs text-muted">{{ $job['order']->product->label() }}</p></td>
                                    <td>{{ $job['step']->label() }}</td>
                                    <td class="min-w-32">{{ $job['slot']->machine->label() }}</td>
                                    <td class="numeric">{{ Decimal::trim($job['order']->planned_quantity) }}</td>
                                    <td class="numeric">{{ Decimal::trim($job['step']->setup_minutes) }}</td>
                                    <td class="numeric">{{ Decimal::trim($job['step']->run_minutes_per_piece) }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $job['slot']->start_at->format('d M Y H:i') }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $job['slot']->end_at->format('d M Y H:i') }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $job['order']->due_date->format('d M Y') }}</td>
                                    <td class="min-w-36">
                                        <x-status-badge :status="$job['isLate'] ? \App\Enums\DueStatus::ScheduledLate : $job['slot']->status" />
                                        @if ($job['waitsFor'])<p class="pt-1 text-xs text-warning">{{ $job['waitsFor'] }} must be scheduled first</p>@endif
                                        @unless ($job['isOpen'])<p class="pt-1 text-xs text-warning">Order {{ strtolower($job['order']->status->label()) }}</p>@endunless
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="10" class="py-10 text-center text-muted">Nothing is scheduled yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-panel>
        </div>

        <div class="fixed inset-x-4 bottom-4 z-40 mx-auto flex max-w-2xl items-start justify-between gap-4 rounded-lg border px-4 py-3 text-sm font-medium shadow-lg data-[type=error]:border-danger data-[type=error]:bg-red-50 data-[type=error]:text-danger data-[type=success]:border-success data-[type=success]:bg-emerald-50 data-[type=success]:text-success" role="status" aria-live="polite" data-message hidden>
            <span data-message-text></span>
            <button type="button" class="cursor-pointer underline" data-message-close>Close</button>
        </div>

        @include('planning.partials.job-dialog')
        @include('planning.partials.capacity-dialog')
    </div>
</x-layouts.app>
