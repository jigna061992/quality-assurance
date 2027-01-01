@props(['title', 'icon' => 'inbox'])
<div class="flex flex-col items-center gap-2 px-4 py-10 text-center text-sm">
    <x-icon :name="$icon" size="size-8" class="text-slate-400" />
    <p class="font-medium">@term($title)</p>
    @if ($slot->isNotEmpty())
        <div class="max-w-prose text-muted">{{ $slot }}</div>
    @endif
</div>
