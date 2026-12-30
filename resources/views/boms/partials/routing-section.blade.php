{{-- Table and summary are drawn by resources/js/routing-editor.js from the operation forms, which hold the submitted fields. --}}
<x-panel title="Routing steps" data-routing-editor>
    <dl class="grid grid-cols-2 gap-px border-b border-line bg-line lg:grid-cols-4" data-routing-summary aria-live="polite">
        @foreach (['steps' => ['Routing steps', ''], 'setup_minutes' => ['Total setup', 'min'], 'run_minutes_per_piece' => ['Total run time', 'min/piece'], 'batch_minutes' => ['Total batch time', 'min']] as $key => [$label, $unit])
            <div class="bg-surface px-4 py-3">
                <dt class="text-xs text-muted">{{ $label }}</dt>
                <dd class="text-lg font-semibold tabular-nums"><span data-total="{{ $key }}">0</span> <span class="text-xs font-normal text-muted">{{ $unit }}</span></dd>
            </div>
        @endforeach
    </dl>

    <div class="flex flex-col gap-1 border-b border-line p-4" data-process-picker>
        <label for="process-search" class="text-sm font-medium">Process</label>
        <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
            <div class="relative min-w-0 flex-1 sm:max-w-xl sm:min-w-64">
                <x-icon name="search" size="size-4" class="pointer-events-none absolute top-3 left-3 text-muted" />
                <input class="field pr-9 pl-9" id="process-search" type="text" role="combobox" aria-expanded="false" aria-controls="process-options" aria-autocomplete="list" aria-describedby="process-message" autocomplete="off" placeholder="Search by process code or name">
                <x-icon name="chevron-down" size="size-4" class="pointer-events-none absolute top-3 right-3 text-muted" />
                <ul id="process-options" role="listbox" aria-label="Processes" class="absolute inset-x-0 z-10 mt-1 max-h-72 overflow-y-auto rounded-lg border border-line bg-surface py-1 text-sm shadow-lg" hidden>
                    @foreach ($processes as $process)
                        @if ($process->isActive())
                            <li id="process-option-{{ $process->id }}" role="option" aria-selected="false" data-value="{{ $process->id }}" data-label="{{ $process->label() }}" class="group flex cursor-pointer items-center gap-3 px-3 py-2 hover:bg-canvas aria-selected:bg-accent/10">
                                <span class="w-20 shrink-0 font-medium break-words tabular-nums">{{ $process->code }}</span>
                                <span class="min-w-0 flex-1">{{ $process->name }}</span>
                                <span class="hidden text-xs text-muted group-data-added:inline">Added</span>
                            </li>
                        @endif
                    @endforeach
                    <li role="presentation" class="px-3 py-2 text-muted" data-no-match hidden>No active process matches your search.</li>
                    @can('processes.manage')
                        <li id="process-option-new" role="option" aria-selected="false" data-new-process class="sticky -bottom-1 -mb-1 flex cursor-pointer items-center gap-2 border-t border-line bg-surface px-3 py-2.5 font-medium text-accent hover:bg-canvas aria-selected:bg-sky-50"><x-icon name="plus" size="size-4" /> Add New Process</li>
                    @endcan
                </ul>
            </div>
            <button type="button" class="btn" data-add-process>Add Selected</button>
            @can('processes.manage')
                <button type="button" class="btn btn-primary" data-create-process><x-icon name="plus" size="size-4" /> Add Process</button>
            @endcan
        </div>
        <p id="process-message" class="text-xs text-danger empty:hidden" role="alert"></p>
        <p class="mt-2 rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-sm font-medium text-success empty:hidden" role="status" data-process-saved></p>
    </div>
    <template data-template="process-option">
        <li role="option" aria-selected="false" class="group flex cursor-pointer items-center gap-3 px-3 py-2 hover:bg-canvas aria-selected:bg-accent/10">
            <span class="w-20 shrink-0 font-medium break-words tabular-nums" data-code></span>
            <span class="min-w-0 flex-1" data-name></span>
            <span class="hidden text-xs text-muted group-data-added:inline">Added</span>
        </li>
    </template>

    <div class="relative overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th scope="col" class="numeric">Step</th>
                    <th scope="col">Process</th>
                    <th scope="col" class="hidden md:table-cell">Machine group</th>
                    <th scope="col" class="hidden md:table-cell">Machine type</th>
                    <th scope="col" class="numeric max-md:hidden">Setup (min)</th>
                    <th scope="col" class="numeric max-md:hidden">Run (min/piece)</th>
                    <th scope="col" class="max-md:hidden">Inspection</th>
                    <th scope="col" class="actions">Actions</th>
                </tr>
            </thead>
            <tbody data-operations>
                <tr><td colspan="8" class="py-8 text-center text-muted">No routing steps yet. Select a process above and add it.</td></tr>
            </tbody>
        </table>
    </div>

    <div class="border-t border-line bg-canvas/60 p-4" data-operation-details hidden>
        <div class="flex items-center justify-between gap-2 pb-4">
            <h3 class="font-semibold">Operation details: <span data-details-title></span></h3>
            <button type="button" class="btn" data-close-details>Done</button>
        </div>
        <div data-rows="step">
            @foreach ($stepRows as $index => $row)
                @include('boms.partials.step-row')
            @endforeach
        </div>
    </div>

    <template data-template="step">@include('boms.partials.step-row', ['index' => '__INDEX__', 'row' => []])</template>
    <template data-template="operation">@include('boms.partials.operation-row')</template>
    <script type="application/json" data-process-catalog>@json($processCatalog)</script>
</x-panel>
