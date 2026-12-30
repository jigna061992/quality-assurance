@props(['sections', 'current'])
{{-- Jumps to the first page of each module the user may open. --}}
<details class="relative hidden shrink-0 lg:block" data-menu>
    <summary class="flex min-h-10 cursor-pointer list-none items-center gap-2 rounded-lg border border-line px-3 text-sm font-medium hover:bg-canvas focus-visible:outline-2 focus-visible:outline-accent [&::-webkit-details-marker]:hidden">
        <span class="sr-only">Module:</span>
        {{ $current['section']['label'] ?? 'Select module' }}
        <x-icon name="chevron-down" size="size-4" class="text-muted" />
    </summary>
    <ul class="absolute right-0 mt-2 w-60 overflow-hidden rounded-xl border border-line bg-surface shadow-lg">
        @foreach ($sections as $section)
            <li><a href="{{ route($section['items'][0]['route']) }}" @class(['menu-link', 'font-semibold' => $current && $current['section']['label'] === $section['label']])><x-icon :name="$section['icon']" size="size-4" class="text-muted" /> {{ $section['label'] }}</a></li>
        @endforeach
    </ul>
</details>
