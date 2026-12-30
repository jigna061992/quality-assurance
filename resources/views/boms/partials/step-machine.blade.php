{{-- Most specific machine choice first; $step needs machineGroup, machineType and machine loaded. --}}
{{ ($step->machine ?? $step->machineType ?? $step->machineGroup)->label() }}
@if ($step->machine || $step->machineType)
    <p class="text-xs text-muted">{{ $step->machine && $step->machineType ? $step->machineType->name.', ' : '' }}{{ $step->machineGroup->name }}</p>
@endif
