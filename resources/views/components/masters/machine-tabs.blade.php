<nav aria-label="Machine master" class="flex gap-6 border-b border-line text-sm">
    @foreach (['machines' => 'Machines', 'machine-types' => 'Machine types', 'machine-groups' => 'Machine groups'] as $prefix => $label)
        <a href="{{ route($prefix.'.index') }}" @class(['-mb-px border-b-2 pb-2', 'border-accent font-semibold' => request()->routeIs($prefix.'.*'), 'border-transparent hover:text-accent' => ! request()->routeIs($prefix.'.*')])>{{ $label }}</a>
    @endforeach
</nav>
