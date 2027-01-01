@props(['subtitle' => null])
{{-- Intro line and actions of a page; the page title is in the header of the layout. --}}
<div class="flex flex-wrap items-center justify-between gap-4">
    @if ($subtitle)
        <p class="max-w-prose text-sm text-muted">@term($subtitle)</p>
    @endif
    @if ($slot->isNotEmpty())
        <div class="ml-auto flex flex-wrap gap-2">{{ $slot }}</div>
    @endif
</div>
