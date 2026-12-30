@props(['bag' => 'default'])
{{-- Lets the server refuse a form that is submitted twice. --}}
<input type="hidden" name="submission_key" value="{{ $errors->getBag($bag)->any() ? old('submission_key', (string) \Illuminate\Support\Str::uuid()) : (string) \Illuminate\Support\Str::uuid() }}">
@error('submission_key', $bag)
    <p role="alert" class="rounded-lg border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">{{ $message }}</p>
@enderror
