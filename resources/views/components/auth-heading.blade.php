@props(['title'])
{{-- Logo and title of the pages outside the dashboard. --}}
<div class="flex flex-col items-center gap-3 text-center">
    <span class="flex size-12 items-center justify-center rounded-xl bg-sidebar text-white"><x-icon name="factory" size="size-6" /></span>
    <div class="flex flex-col gap-1">
        <h1 class="text-2xl font-semibold">{{ $title }}</h1>
        <p class="text-sm text-muted">Production and Quality Management System</p>
    </div>
</div>
