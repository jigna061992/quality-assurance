<x-panel title="Recent Activities">
    @if ($activities->isEmpty())
        <x-empty-state title="No activity yet">@term('Changes to BOMs are listed here.')</x-empty-state>
    @else
        <ul class="divide-y divide-line text-sm">
            @foreach ($activities as $activity)
                <li class="flex flex-col gap-0.5 px-4 py-3">
                    <p><a href="{{ route('boms.show', $activity->bom) }}" class="font-medium text-accent hover:underline">{{ $activity->bom->number() }}</a> {{ $activity->event_type->label() }}</p>
                    @if ($activity->description)
                        <p class="text-muted">{{ $activity->description }}</p>
                    @endif
                    <p class="text-xs text-muted">{{ $activity->user?->name ?? 'System' }}, <time datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->format('d M Y H:i') }}</time></p>
                </li>
            @endforeach
        </ul>
    @endif
</x-panel>
