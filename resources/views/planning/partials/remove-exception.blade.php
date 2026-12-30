@can('planning.manage_calendar')
    <form method="POST" action="{{ route('planning.exceptions.destroy', $exception) }}" data-confirm="Remove {{ $exception->name }} from the calendar? Affected jobs are not scheduled again by themselves.">
        @csrf
        @method('DELETE')
        <button class="cursor-pointer font-medium text-danger hover:underline">Remove</button>
    </form>
@endcan
