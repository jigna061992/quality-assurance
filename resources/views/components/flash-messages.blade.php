@foreach (['success' => 'border-success/30 bg-success/10 text-success', 'warning' => 'border-warning/30 bg-warning/10 text-warning', 'error' => 'border-danger/30 bg-danger/10 text-danger'] as $type => $classes)
    @if (session($type))
        <p role="status" class="rounded-lg border px-4 py-3 text-sm font-medium {{ $classes }}">@term(session($type))</p>
    @endif
@endforeach
