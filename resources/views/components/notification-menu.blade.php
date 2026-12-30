{{-- The application does not send notifications yet, so the list is always empty. --}}
<details class="relative shrink-0" data-menu>
    <summary class="flex cursor-pointer list-none rounded-lg p-2 text-muted hover:bg-canvas hover:text-ink focus-visible:outline-2 focus-visible:outline-accent [&::-webkit-details-marker]:hidden">
        <x-icon name="bell" /><span class="sr-only">Notifications</span>
    </summary>
    <div class="absolute -right-14 mt-2 w-72 rounded-xl border border-line bg-surface shadow-lg sm:right-0">
        <x-empty-state title="No notifications" icon="bell">Alerts will appear here once the application sends them.</x-empty-state>
    </div>
</details>
