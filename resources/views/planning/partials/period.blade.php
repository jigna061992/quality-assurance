{{-- Period switch of the schedule board and the load view. $route, $from, $numberOfDays --}}
<form method="GET" action="{{ route($route) }}" class="flex flex-wrap items-end gap-3">
    <a href="{{ route($route, ['from' => $from->subDays($numberOfDays)->toDateString(), 'days' => $numberOfDays]) }}" class="btn">Previous</a>
    <a href="{{ route($route, ['days' => $numberOfDays]) }}" class="btn">Today</a>
    <a href="{{ route($route, ['from' => $from->addDays($numberOfDays)->toDateString(), 'days' => $numberOfDays]) }}" class="btn">Next</a>
    <label class="flex flex-col gap-1 text-sm font-medium">From <input class="field" type="date" name="from" value="{{ $from->toDateString() }}" required></label>
    <label class="flex flex-col gap-1 text-sm font-medium">Show
        <select class="field" name="days">
            @foreach ([1 => '1 day', 3 => '3 days', 7 => '1 week'] as $days => $label)
                <option value="{{ $days }}" @selected($days === $numberOfDays)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <button class="btn">Show</button>
</form>
