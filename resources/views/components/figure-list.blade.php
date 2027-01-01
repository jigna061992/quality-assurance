@props(['figures'])
{{-- $figures: label => value; null means that the figure is not recorded yet. --}}
<dl class="divide-y divide-line text-sm">
    @foreach ($figures as $label => $value)
        <div class="flex items-center justify-between gap-4 px-4 py-2.5">
            <dt class="text-muted">@term($label)</dt>
            <dd @class(['text-right tabular-nums', 'font-semibold' => $value !== null, 'text-muted' => $value === null])>{{ $value ?? 'No data yet' }}</dd>
        </div>
    @endforeach
</dl>
