@props(['percent', 'label' => 'Progress'])
<div {{ $attributes->merge(['class' => 'flex min-w-28 items-center gap-2']) }}>
    <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-label="{{ $label }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}">
        <div @class(['h-full', 'bg-success' => $percent === 100, 'bg-accent' => $percent < 100]) style="width: {{ $percent }}%"></div>
    </div>
    <span class="text-xs font-medium tabular-nums">{{ $percent }}%</span>
</div>
