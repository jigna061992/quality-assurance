<x-layouts.app title="Production Calendar">
    <x-page-header subtitle="Working hours of the factory. The schedule and the machine load follow them.">
        @can('planning.manage_calendar')
            <a href="{{ route('planning.shifts.create') }}" class="btn btn-primary">New shift</a>
        @endcan
    </x-page-header>

    <x-panel title="Shifts">
        <div class="relative overflow-x-auto">
            <table class="data-table">
                <thead><tr><th scope="col">Shift</th><th scope="col">Working hours</th><th scope="col">Break</th><th scope="col">Working days</th><th scope="col" class="numeric">Working minutes</th><th scope="col">Status</th><th scope="col" class="actions"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($shifts as $shift)
                        <tr>
                            <td class="font-medium">{{ $shift->name }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ substr($shift->start_time, 0, 5) }} – {{ substr($shift->end_time, 0, 5) }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ $shift->break_start === null ? 'None' : substr($shift->break_start, 0, 5).' – '.substr($shift->break_end, 0, 5) }}</td>
                            <td>{{ $shift->workingDayNames() }}</td>
                            <td class="numeric">{{ $shift->workingMinutes() }}</td>
                            <td><x-status-badge :status="$shift->status" /></td>
                            <td class="actions">
                                @can('planning.manage_calendar')
                                    <a href="{{ route('planning.shifts.edit', $shift) }}" class="font-medium hover:text-accent">Edit</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-10 text-center text-muted">No shifts yet. Without a shift nothing can be scheduled.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-panel>

    <div class="grid gap-6 xl:grid-cols-2 xl:items-start">
        <x-panel title="Holidays" id="holidays">
            @can('planning.manage_calendar')
                <form method="POST" action="{{ route('planning.holidays.store') }}" class="grid gap-4 border-b border-line p-4 sm:grid-cols-2">
                    @csrf
                    <x-form-errors bag="holiday" class="sm:col-span-2" />
                    @php($isOld = $errors->getBag('holiday')->any())
                    <x-form-field label="Holiday name" name="holiday-name">
                        <input class="field" id="holiday-name" name="name" value="{{ $isOld ? old('name') : '' }}" maxlength="255" required>
                    </x-form-field>
                    <x-form-field label="Date" name="holiday-date">
                        <input class="field" id="holiday-date" type="date" name="date" value="{{ $isOld ? old('date') : '' }}" required>
                    </x-form-field>
                    <x-form-field label="Description (optional)" name="holiday-description" class="sm:col-span-2">
                        <input class="field" id="holiday-description" name="description" value="{{ $isOld ? old('description') : '' }}" maxlength="1000">
                    </x-form-field>
                    <div><button class="btn btn-primary">Add holiday</button></div>
                </form>
            @endcan
            <ul class="divide-y divide-line text-sm">
                @forelse ($holidays as $holiday)
                    <li class="flex items-start justify-between gap-4 px-4 py-3">
                        <div><p class="font-medium">{{ $holiday->start_at->format('D d M Y') }}: {{ $holiday->name }}</p><p class="text-muted">{{ $holiday->description }}</p></div>
                        @include('planning.partials.remove-exception', ['exception' => $holiday])
                    </li>
                @empty
                    <li class="px-4 py-8 text-center text-muted">No holidays.</li>
                @endforelse
            </ul>
        </x-panel>

        <x-panel title="Machine unavailability" id="unavailability">
            @can('planning.manage_calendar')
                <form method="POST" action="{{ route('planning.unavailability.store') }}" class="grid gap-4 border-b border-line p-4 sm:grid-cols-2" data-confirm="Mark this machine as unavailable? Jobs scheduled in this time move to the Maintenance Affected list.">
                    @csrf
                    <x-form-errors bag="unavailability" class="sm:col-span-2" />
                    @php($isOld = $errors->getBag('unavailability')->any())
                    <x-form-field label="Machine" name="unavailable-machine">
                        <select class="field" id="unavailable-machine" name="machine_id" required>
                            <option value="">Select</option>
                            @foreach ($machines as $machine)
                                <option value="{{ $machine->id }}" @selected($isOld && old('machine_id') == $machine->id)>{{ $machine->label() }}</option>
                            @endforeach
                        </select>
                    </x-form-field>
                    <x-form-field label="Reason" name="unavailable-reason">
                        <input class="field" id="unavailable-reason" name="reason" value="{{ $isOld ? old('reason') : '' }}" maxlength="150" placeholder="Maintenance" required>
                    </x-form-field>
                    <x-form-field label="Start" name="unavailable-start">
                        <input class="field" id="unavailable-start" type="datetime-local" name="start_at" value="{{ $isOld ? old('start_at') : '' }}" required>
                    </x-form-field>
                    <x-form-field label="End" name="unavailable-end">
                        <input class="field" id="unavailable-end" type="datetime-local" name="end_at" value="{{ $isOld ? old('end_at') : '' }}" required>
                    </x-form-field>
                    <div><button class="btn btn-primary">Mark as unavailable</button></div>
                </form>
            @endcan
            <ul class="divide-y divide-line text-sm">
                @forelse ($unavailability as $block)
                    <li class="flex items-start justify-between gap-4 px-4 py-3">
                        <div>
                            <p class="font-medium">{{ $block->machine->label() }}: {{ $block->name }}</p>
                            <p class="text-muted tabular-nums">{{ $block->start_at->format('d M Y H:i') }} to {{ $block->end_at->format('d M Y H:i') }}</p>
                        </div>
                        @include('planning.partials.remove-exception', ['exception' => $block])
                    </li>
                @empty
                    <li class="px-4 py-8 text-center text-muted">No machine is marked as unavailable.</li>
                @endforelse
            </ul>
        </x-panel>
    </div>
</x-layouts.app>
