@props(['label', 'name', 'form'])
{{-- Field of a page with several forms: $form is the prefix of the id and the name of the error bag. --}}
<div class="flex min-w-0 flex-col gap-1">
    <label for="{{ $form }}-{{ $name }}" class="text-sm font-medium">{{ $label }}</label>
    {{ $slot }}
    @error($name, $form)
        <p class="text-xs text-danger">{{ $message }}</p>
    @enderror
</div>
