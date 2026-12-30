{{-- The worked example of the scope document. Fixed text, never mixed with live figures. --}}
<x-panel title="Worked example: 500 Steel Brackets (SB-10)">
    <x-slot:actions><span class="rounded-full bg-warning/10 px-2.5 py-0.5 text-xs font-medium text-warning">Demo example, not live data</span></x-slot:actions>
    <ol class="grid gap-px bg-line sm:grid-cols-2 xl:grid-cols-5">
        @foreach ([
            ['Order', '525 pieces planned', '500 ordered plus 25 extra'],
            ['Material', '210 kg steel', '525 × 0.4 kg, 0% wastage'],
            ['Production', '3 processes', 'Cutting, bending, welding'],
            ['Inspection', '525 inspected', 'Length and weld'],
            ['Result', '507 accepted, added to stock', '18 rejected, 3.4%'],
        ] as [$stage, $figure, $detail])
            <li class="flex flex-col gap-1 bg-surface p-4 text-sm">
                <span class="text-xs text-muted">{{ $loop->iteration }}. {{ $stage }}</span>
                <span class="font-semibold">{{ $figure }}</span>
                <span class="text-muted">{{ $detail }}</span>
            </li>
        @endforeach
    </ol>
</x-panel>
