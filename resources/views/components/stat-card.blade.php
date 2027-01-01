@props(['label', 'icon', 'href', 'value' => null, 'note' => null])
{{-- A null value means that the application does not record this figure yet. --}}
<a href="{{ $href }}" class="flex items-start justify-between gap-2 rounded-xl border border-line bg-surface p-4 shadow-xs transition-colors hover:border-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
    <dl class="flex min-w-0 flex-col gap-1">
        <dt class="text-sm text-muted">@term($label)</dt>
        @if ($value === null)
            <dd class="py-1.5 text-sm font-medium text-muted">No data yet</dd>
        @else
            <dd class="text-3xl font-semibold">{{ $value }}</dd>
        @endif
        @if ($note)
            <dd class="text-xs text-muted">{{ $note }}</dd>
        @endif
    </dl>
    <span @class(['flex size-9 shrink-0 items-center justify-center rounded-lg', 'bg-accent/10 text-accent' => $value !== null, 'bg-slate-100 text-slate-500' => $value === null])><x-icon :name="$icon" /></span>
</a>
