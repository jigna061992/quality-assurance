@props(['route', 'machineGroups' => null])
<form method="GET" action="{{ route($route) }}" class="grid gap-4 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-[2fr_2fr_1fr_auto] xl:items-end">
    <x-form-field label="Search" name="search">
        <input class="field" id="search" type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="Code or name">
    </x-form-field>
    @if ($machineGroups)
        <x-form-field label="Machine group" name="machine_group_id">
            <select class="field" id="machine_group_id" name="machine_group_id">
                <option value="">All groups</option>
                @foreach ($machineGroups as $group)
                    <option value="{{ $group->id }}" @selected(request('machine_group_id') == $group->id)>{{ $group->name }}</option>
                @endforeach
            </select>
        </x-form-field>
    @endif
    <x-form-field label="Status" name="status">
        <select class="field" id="status" name="status">
            <option value="">All</option>
            @foreach (\App\Enums\RecordStatus::cases() as $status)
                <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
    </x-form-field>
    <div class="flex gap-2">
        <button class="btn">Filter</button>
        @if (request()->hasAny(['search', 'status', 'machine_group_id']))
            <a href="{{ route($route) }}" class="btn border-transparent">Clear</a>
        @endif
    </div>
</form>
