@props(['label', 'name', 'required' => false, 'hint' => null, 'prefix' => 'new-process'])
{{-- Field of a "create record" dialog; the script of the dialog writes the error text. --}}
<div {{ $attributes->merge(['class' => 'flex min-w-0 flex-col gap-1 [&[hidden]]:hidden']) }}>
    <label for="{{ $prefix }}-{{ $name }}" class="text-sm font-medium">@term($label)@if ($required) <span class="text-danger" aria-hidden="true">*</span>@endif</label>
    {{ $slot }}
    @if ($hint)
        <p class="text-xs text-muted">@term($hint)</p>
    @endif
    <p class="text-xs text-danger empty:hidden" id="{{ $prefix }}-{{ $name }}-error" data-error-for="{{ $name }}"></p>
</div>
