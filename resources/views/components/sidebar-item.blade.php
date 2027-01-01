@props(['item', 'isCurrent'])
<li>
    <a href="{{ route($item['route']) }}" class="nav-link" @if ($isCurrent) aria-current="page" @endif>
        <span class="flex-1">{{ $item['label'] }}</span>
        @if ($item['isPlanned'])
            <span class="rounded-sm bg-white/10 px-1.5 text-[0.6875rem] font-normal text-slate-300">Soon</span>
        @endif
    </a>
</li>
