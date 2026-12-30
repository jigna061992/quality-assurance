@props(['name', 'size' => 'size-9 text-sm'])
@php
    $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
    $initials = collect(count($words) > 1 ? [$words[0], end($words)] : $words)->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))->join('');
@endphp
<span {{ $attributes->merge(['class' => "flex shrink-0 items-center justify-center rounded-full bg-sidebar font-semibold text-white {$size}"]) }} aria-hidden="true">{{ $initials }}</span>
