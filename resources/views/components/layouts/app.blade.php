@props(['title'])
@inject('navigation', 'App\Support\Navigation')
@guest
    <x-layouts.guest :$title>{{ $slot }}</x-layouts.guest>
@else
    @php
        $sections = $navigation->sectionsFor(auth()->user());
        $current = $navigation->current($sections);
    @endphp
    <x-layouts.base :$title>
        <x-slot:head>
            {{-- Runs before the first paint so that a collapsed sidebar does not flash open. --}}
            <script>
                try { var sidebar = localStorage.getItem('sidebar'); } catch (error) {}
                document.documentElement.dataset.sidebar = sidebar || (window.innerWidth < 1024 ? 'collapsed' : 'expanded');
            </script>
        </x-slot:head>

        <a href="#content" class="btn sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50">Skip to content</a>
        <div class="flex min-h-dvh">
            <x-sidebar :$sections :$current />
            <div class="fixed inset-0 z-30 hidden bg-slate-900/50 drawer-open:block" data-drawer-close></div>

            <div class="flex min-w-0 flex-1 flex-col" data-page>
                <x-header :$title :$sections :$current />
                <main id="content" tabindex="-1" class="mx-auto flex w-full max-w-screen-2xl flex-col gap-6 px-4 py-6 focus:outline-none sm:px-6">
                    <x-flash-messages />
                    {{ $slot }}
                </main>
            </div>
        </div>
    </x-layouts.base>
@endguest
