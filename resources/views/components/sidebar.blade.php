@props(['sections', 'current'])
<aside id="sidebar" class="invisible fixed inset-y-0 left-0 z-40 flex w-72 -translate-x-full flex-col bg-sidebar transition-[translate,width,visibility] duration-200 motion-reduce:transition-none drawer-open:visible drawer-open:translate-x-0 md:visible md:sticky md:h-dvh md:w-64 md:shrink-0 md:translate-x-0 rail:w-18">
    <div class="flex h-16 shrink-0 items-center gap-3 border-b border-white/10 px-4">
        <a href="{{ route('dashboard') }}" class="relative flex min-w-0 flex-1 items-center gap-3 rounded-lg text-white focus-visible:outline-2 focus-visible:outline-white">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-accent"><x-icon name="factory" /></span>
            <span class="flex flex-col leading-tight whitespace-nowrap rail:sr-only">
                <span class="text-sm font-semibold md:text-base">Production &amp; Quality</span>
                <span class="text-xs text-slate-300">Management System</span>
            </span>
        </a>
        <button type="button" class="cursor-pointer rounded-lg p-1.5 text-slate-300 hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-white md:hidden" data-drawer-close aria-label="Close menu"><x-icon name="x" /></button>
    </div>

    <nav aria-label="Main" class="flex flex-1 flex-col gap-1 overflow-x-hidden overflow-y-auto p-3 [scrollbar-color:var(--color-slate-500)_transparent] [scrollbar-width:thin]">
        @foreach ($sections as $section)
            @php($isCurrentSection = $current && $current['section']['label'] === $section['label'])
            @if (! $section['isGroup'])
                <a href="{{ route($section['items'][0]['route']) }}" title="{{ $section['label'] }}" class="nav-link rail:justify-center" @if ($isCurrentSection) aria-current="page" @endif>
                    <x-icon :name="$section['icon']" />
                    <span class="whitespace-nowrap rail:sr-only">{{ $section['label'] }}</span>
                </a>
            @else
                <details class="group" data-nav-section @if ($isCurrentSection) open @endif>
                    <summary title="{{ $section['label'] }}" @class(['nav-link list-none rail:justify-center [&::-webkit-details-marker]:hidden', 'font-medium text-white rail:bg-sidebar-active' => $isCurrentSection])>
                        <x-icon :name="$section['icon']" />
                        <span class="min-w-0 flex-1 rail:sr-only">{{ $section['label'] }}</span>
                        <x-icon name="chevron-down" size="size-4" class="transition-transform group-open:rotate-180 motion-reduce:transition-none rail:hidden" />
                    </summary>
                    <ul class="ml-5 flex flex-col gap-1 border-l border-white/15 py-1 pl-3 rail:hidden">
                        @foreach (collect($section['items'])->chunkWhile(fn ($item, $key, $chunk) => $item['group'] !== null && $item['group'] === $chunk->last()['group']) as $items)
                            @php($group = $items->first()['group'])
                            @if ($group === null)
                                <x-sidebar-item :item="$items->first()" :is-current="$isCurrentSection && $current['item']['route'] === $items->first()['route']" />
                            @else
                                @php($isCurrentGroup = $isCurrentSection && $current['item']['group'] === $group)
                                <li>
                                    <details class="group/submenu" @if ($isCurrentGroup) open @endif>
                                        <summary @class(['nav-link list-none [&::-webkit-details-marker]:hidden', 'font-medium text-white' => $isCurrentGroup])>
                                            <span class="min-w-0 flex-1">{{ $group }}</span>
                                            <x-icon name="chevron-down" size="size-4" class="transition-transform group-open/submenu:rotate-180 motion-reduce:transition-none" />
                                        </summary>
                                        <ul class="ml-3 flex flex-col gap-1 border-l border-white/15 py-1 pl-2">
                                            @foreach ($items as $item)
                                                <x-sidebar-item :item="$item" :is-current="$isCurrentSection && $current['item']['route'] === $item['route']" />
                                            @endforeach
                                        </ul>
                                    </details>
                                </li>
                            @endif
                        @endforeach
                    </ul>
                </details>
            @endif
        @endforeach
    </nav>
</aside>
