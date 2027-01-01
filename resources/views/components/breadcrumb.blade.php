@props(['current'])
{{-- The page title follows directly below, so the trail ends at the menu entry the page belongs to. --}}
@php($isDashboard = request()->routeIs('dashboard'))
<nav aria-label="Breadcrumb" class="hidden text-xs text-muted sm:block">
    <ol class="flex items-center gap-1.5">
        <li><a href="{{ route('dashboard') }}" class="hover:text-accent" @if ($isDashboard) aria-current="page" @endif>Dashboard</a></li>
        @if ($current && ! $isDashboard)
            <li class="flex items-center gap-1.5"><x-icon name="chevron-right" size="size-3" />{{ $current['section']['label'] }}</li>
            @if ($current['item']['group'] !== null)
                <li class="flex items-center gap-1.5"><x-icon name="chevron-right" size="size-3" />{{ $current['item']['group'] }}</li>
            @endif
            <li class="flex items-center gap-1.5"><x-icon name="chevron-right" size="size-3" /><a href="{{ route($current['item']['route']) }}" class="hover:text-accent" @if (request()->routeIs($current['item']['route'])) aria-current="page" @endif>{{ $current['item']['label'] }}</a></li>
        @endif
    </ol>
</nav>
