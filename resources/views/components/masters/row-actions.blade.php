@props(['record', 'prefix', 'consequence' => 'It can no longer be selected for new BOM steps.'])
<div class="flex flex-wrap justify-end gap-x-4 gap-y-1">
    <a href="{{ route($prefix.'.edit', $record) }}" class="font-medium hover:text-accent">Edit</a>
    <form method="POST" action="{{ route($prefix.'.status', $record) }}" @if ($record->isActive()) data-confirm="Deactivate {{ $record->label() }}? @term($consequence)" @endif>
        @csrf
        @method('PATCH')
        <button class="cursor-pointer font-medium hover:text-accent">{{ $record->isActive() ? 'Deactivate' : 'Activate' }}</button>
    </form>
</div>
