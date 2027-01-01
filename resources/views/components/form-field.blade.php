@props(['label', 'name', 'for' => null, 'hint' => null])
{{-- $name is the validation key, for example materials.0.quantity --}}
<div {{ $attributes->merge(['class' => 'flex min-w-0 flex-col gap-1']) }}>
    <label for="{{ $for ?? $name }}" class="text-sm font-medium">@term($label)</label>
    {{ $slot }}
    @if ($hint)
        <p class="text-xs text-muted">@term($hint)</p>
    @endif
    @error($name)
        <p class="text-xs text-danger">@term($message)</p>
    @enderror
</div>
