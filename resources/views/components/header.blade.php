@props(['title', 'sections', 'current'])
@php
    $user = auth()->user();
    $roles = $user->getRoleNames()->join(', ');
@endphp
<header class="sticky top-0 z-20 flex min-h-16 items-center gap-3 border-b border-line bg-surface px-4 py-2 sm:px-6">
    <button type="button" class="-ml-2 cursor-pointer rounded-lg p-2 text-muted hover:bg-canvas hover:text-ink focus-visible:outline-2 focus-visible:outline-accent" data-sidebar-toggle aria-controls="sidebar" aria-label="Toggle menu"><x-icon name="panel-left" /></button>

    <div class="flex min-w-0 flex-1 flex-col">
        <x-breadcrumb :$current />
        <h1 class="line-clamp-2 text-lg leading-tight font-semibold">{{ $title }}</h1>
    </div>

    <x-module-switcher :$sections :$current />
    <x-notification-menu />

    <details class="relative shrink-0" data-menu>
        <summary class="flex cursor-pointer list-none items-center gap-3 rounded-lg p-1.5 hover:bg-canvas focus-visible:outline-2 focus-visible:outline-accent [&::-webkit-details-marker]:hidden">
            <x-avatar :name="$user->name" />
            <span class="hidden max-w-56 flex-col text-sm leading-tight sm:flex">
                <span class="truncate font-medium">{{ $user->name }}</span>
                <span class="truncate text-xs text-muted">{{ $roles ?: 'No role assigned' }}</span>
            </span>
            <span class="sr-only">Account menu</span>
            <x-icon name="chevron-down" size="size-4" class="text-muted" />
        </summary>
        <div class="absolute right-0 mt-2 w-60 overflow-hidden rounded-xl border border-line bg-surface shadow-lg">
            <div class="border-b border-line px-4 py-3 text-sm sm:hidden">
                <p class="font-medium break-words">{{ $user->name }}</p>
                <p class="text-xs text-muted">{{ $roles ?: 'No role assigned' }}</p>
            </div>
            <a href="{{ route('profile') }}" class="menu-link"><x-icon name="user" size="size-4" class="text-muted" /> My Profile</a>
            <form method="POST" action="{{ route('logout') }}" class="border-t border-line">
                @csrf
                <button class="menu-link text-danger"><x-icon name="log-out" size="size-4" /> Logout</button>
            </form>
        </div>
    </details>
</header>
