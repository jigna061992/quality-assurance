@props(['passed'])
<span @class(['rounded-full px-2.5 py-0.5 text-xs font-medium', 'bg-success/10 text-success' => $passed, 'bg-danger/10 text-danger' => ! $passed])>{{ $passed ? 'Pass' : 'Fail' }}</span>
