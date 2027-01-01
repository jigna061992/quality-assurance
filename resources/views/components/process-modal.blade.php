{{-- Must stay outside the BOM form: it contains a form of its own, sent by resources/js/process-modal.js. --}}
@php($required = new \Illuminate\Support\HtmlString(' <span class="text-danger" aria-hidden="true">*</span>'))
<dialog data-process-modal aria-labelledby="process-modal-title" class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-3xl overflow-hidden rounded-xl border border-line bg-surface p-0 text-ink shadow-lg backdrop:bg-slate-900/50">
    <form method="POST" action="{{ route('api.processes.store') }}" class="flex max-h-[calc(100dvh-2rem)] flex-col" novalidate>
        @csrf
        <div class="flex items-start justify-between gap-4 border-b border-line px-4 py-3 sm:px-6">
            <div>
                <h2 id="process-modal-title" class="text-lg font-semibold">Add New Process</h2>
                <p class="text-sm text-muted">@term('Saved in the Process Master, so every BOM can use it.') Fields marked{{ $required }} are required.</p>
            </div>
            <button type="button" class="cursor-pointer rounded-lg p-2 text-muted hover:bg-canvas hover:text-ink focus-visible:outline-2 focus-visible:outline-accent" data-modal-close><x-icon name="x" /><span class="sr-only">Close</span></button>
        </div>

        <div class="flex min-h-0 flex-col gap-6 overflow-y-auto p-4 sm:px-6">
            <p class="rounded-lg border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger empty:hidden" role="alert" data-modal-error></p>

            <fieldset class="grid gap-4 sm:grid-cols-2">
                <legend class="pb-3 font-semibold">Basic information</legend>
                <x-modal-field label="Process name" name="name" required>
                    <input class="field" id="new-process-name" name="name" maxlength="255" autocomplete="off" required>
                </x-modal-field>
                <x-modal-field label="Process code" name="code" required>
                    <input class="field" id="new-process-code" name="code" maxlength="50" autocomplete="off" required>
                </x-modal-field>
                <x-modal-field label="Description" name="description" class="sm:col-span-2">
                    <textarea class="field" id="new-process-description" name="description" rows="2" maxlength="2000"></textarea>
                </x-modal-field>
                <x-modal-field label="Status" name="status" hint="Only active processes can be used in a BOM.">
                    <select class="field" id="new-process-status" name="status">
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}">{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </x-modal-field>
            </fieldset>

            <fieldset class="grid gap-4 border-t border-line pt-4 sm:grid-cols-2">
                <legend class="float-left font-semibold sm:col-span-2">Machine configuration</legend>
                <x-modal-field label="Machine group" name="machine_group_id" required>
                    <select class="field" id="new-process-machine_group_id" name="machine_group_id" required>
                        <option value="">Select</option>
                        @foreach ($machineGroups as $group)
                            <option value="{{ $group->id }}">{{ $group->label() }}</option>
                        @endforeach
                    </select>
                </x-modal-field>
                <x-modal-field label="Machine type" name="default_machine_type_id" required>
                    <select class="field" id="new-process-default_machine_type_id" name="default_machine_type_id" required></select>
                </x-modal-field>
                <x-modal-field label="Default machine (optional)" name="default_machine_id">
                    <select class="field" id="new-process-default_machine_id" name="default_machine_id"></select>
                </x-modal-field>
            </fieldset>

            <fieldset class="grid gap-4 border-t border-line pt-4 sm:grid-cols-2">
                <legend class="float-left font-semibold sm:col-span-2">Time configuration</legend>
                <x-modal-field label="Setup time (minutes)" name="default_setup_minutes" required>
                    <input class="field" id="new-process-default_setup_minutes" name="default_setup_minutes" inputmode="decimal" autocomplete="off" required>
                </x-modal-field>
                <x-modal-field label="Run time (minutes per piece)" name="default_run_minutes_per_piece" required>
                    <input class="field" id="new-process-default_run_minutes_per_piece" name="default_run_minutes_per_piece" inputmode="decimal" autocomplete="off" required>
                </x-modal-field>
                <label class="flex items-center gap-2 text-sm sm:col-span-2">
                    <input type="hidden" name="is_batch_process" value="0">
                    <input type="checkbox" class="size-4 accent-accent" name="is_batch_process" value="1" data-shows="batch">
                    Parts are processed in batches, for example in an oven
                </label>
                <x-modal-field label="Batch time (minutes)" name="default_batch_minutes" hint="Leave empty to enter it on each BOM. Run time may be 0 for a batch process." data-shown-by="batch" hidden>
                    <input class="field" id="new-process-default_batch_minutes" name="default_batch_minutes" inputmode="decimal" autocomplete="off">
                </x-modal-field>
            </fieldset>

            <fieldset class="grid gap-4 border-t border-line pt-4">
                <legend class="float-left font-semibold">Inspection configuration</legend>
                <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm" role="radiogroup" aria-labelledby="new-process-inspection">
                    <span id="new-process-inspection" class="font-medium">Inspection required?</span>
                    <label class="flex items-center gap-2"><input type="radio" class="size-4 accent-accent" name="inspection_required" value="1" data-shows="inspection"> Yes</label>
                    <label class="flex items-center gap-2"><input type="radio" class="size-4 accent-accent" name="inspection_required" value="0" checked> No</label>
                </div>
                <x-modal-field label="Inspection notes (optional)" name="inspection_notes" data-shown-by="inspection" hidden>
                    <textarea class="field" id="new-process-inspection_notes" name="inspection_notes" rows="2" maxlength="2000"></textarea>
                </x-modal-field>
            </fieldset>
        </div>

        <div class="flex justify-end gap-2 border-t border-line bg-canvas/60 px-4 py-3 sm:px-6">
            <button type="button" class="btn" data-modal-close>Cancel</button>
            <button class="btn btn-primary">Save Process</button>
        </div>
    </form>
    <script type="application/json" data-machine-catalog>@json($machineCatalog)</script>
</dialog>
