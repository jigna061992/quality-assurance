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
                        <span class="flex-1 whitespace-nowrap rail:sr-only">{{ $section['label'] }}</span>
                        <x-icon name="chevron-down" size="size-4" class="transition-transform group-open:rotate-180 motion-reduce:transition-none rail:hidden" />
                    </summary>
                    <ul class="ml-5 flex flex-col gap-1 border-l border-white/15 py-1 pl-3 rail:hidden">
                        @foreach ($section['items'] as $item)
                            <li>
                                <a href="{{ route($item['route']) }}" class="nav-link whitespace-nowrap" @if ($isCurrentSection && $current['item']['route'] === $item['route']) aria-current="page" @endif>
                                    <span class="flex-1">{{ $item['label'] }}</span>
                                    @if ($item['isPlanned'])
                                        <span class="rounded-sm bg-white/10 px-1.5 text-[0.6875rem] font-normal text-slate-300">Soon</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        @endforeach
    </nav>
</aside>
