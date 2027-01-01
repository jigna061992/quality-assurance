@props(['bag' => 'default'])
@if ($errors->getBag($bag)->any())
    <div role="alert" {{ $attributes->class('rounded-lg border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger') }}>
        @foreach ($errors->getBag($bag)->all() as $message)
            <p>@term($message)</p>
        @endforeach
    </div>
@endif
