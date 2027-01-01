@props(['name', 'autocomplete' => 'new-password'])
{{-- Password field with a button that shows what was typed. --}}
<div class="relative">
    <input class="field pr-16" id="{{ $name }}" type="password" name="{{ $name }}" required autocomplete="{{ $autocomplete }}" @error($name) aria-invalid="true" @enderror>
    <button type="button" class="absolute inset-y-0 right-0 cursor-pointer rounded-lg px-3 text-sm font-medium text-muted hover:text-ink focus-visible:outline-2 focus-visible:outline-accent" data-password-toggle="{{ $name }}" aria-pressed="false">Show</button>
</div>
