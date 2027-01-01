@props(['title' => null])
<section {{ $attributes->merge(['class' => 'rounded-xl border border-line bg-surface shadow-xs']) }}>
    @if ($title)
        <div class="flex min-h-14 flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-2">
            <h2 class="font-semibold">@term($title)</h2>
            {{ $actions ?? '' }}
        </div>
    @endif
    {{ $slot }}
</section>
