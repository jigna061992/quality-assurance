{{-- Must stay outside the BOM form: it contains a form of its own, sent by resources/js/material-modal.js. --}}
<dialog data-material-modal data-needs-bom="@term('It can be used here once it has an active BOM.')" data-inactive="@term('It is inactive, so it cannot be used in a BOM yet.')" aria-labelledby="material-modal-title" class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-2xl overflow-hidden rounded-xl border border-line bg-surface p-0 text-ink shadow-lg backdrop:bg-slate-900/50">
    <form method="POST" action="{{ route('api.items.store') }}" class="flex max-h-[calc(100dvh-2rem)] flex-col" novalidate>
        @csrf
        <div class="flex items-start justify-between gap-4 border-b border-line px-4 py-3 sm:px-6">
            <div>
                <h2 id="material-modal-title" class="text-lg font-semibold">Add New Material</h2>
                <p class="text-sm text-muted">@term('Saved in the Item Master, so every BOM can use it. Fields marked') <span class="text-danger" aria-hidden="true">*</span> are required.</p>
            </div>
            <button type="button" class="cursor-pointer rounded-lg p-2 text-muted hover:bg-canvas hover:text-ink focus-visible:outline-2 focus-visible:outline-accent" data-modal-close><x-icon name="x" /><span class="sr-only">Close</span></button>
        </div>

        <div class="grid min-h-0 gap-4 overflow-y-auto p-4 sm:grid-cols-2 sm:px-6">
            <p class="rounded-lg border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger empty:hidden sm:col-span-2" role="alert" data-modal-error></p>

            <x-modal-field prefix="new-material" label="Material name" name="name" required>
                <input class="field" id="new-material-name" name="name" maxlength="255" autocomplete="off" required>
            </x-modal-field>
            <x-modal-field prefix="new-material" label="Material code" name="code" required>
                <input class="field" id="new-material-code" name="code" maxlength="50" autocomplete="off" required>
            </x-modal-field>
            <x-modal-field prefix="new-material" label="Material type" name="type" required hint="A product can be used as a material once it has an active BOM.">
                <select class="field" id="new-material-type" name="type" required>
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </x-modal-field>
            <x-modal-field prefix="new-material" label="Unit of measurement" name="unit" required>
                <select class="field" id="new-material-unit" name="unit" required>
                    <option value="">Select</option>
                    @foreach ($units as $unit)
                        <option>{{ $unit }}</option>
                    @endforeach
                </select>
            </x-modal-field>
            <x-modal-field prefix="new-material" label="Category (optional)" name="category">
                <input class="field" id="new-material-category" name="category" maxlength="100" autocomplete="off">
            </x-modal-field>
            <x-modal-field prefix="new-material" label="Minimum stock level" name="minimum_stock">
                <input class="field" id="new-material-minimum_stock" name="minimum_stock" inputmode="decimal" value="0" autocomplete="off">
            </x-modal-field>
            <x-modal-field prefix="new-material" label="Expiry tracking" name="tracks_expiry" :hint="$requiresExpiry ? 'Every raw material of this industry tracks expiry.' : 'If required, every batch needs an expiry date.'">
                <select class="field" id="new-material-tracks_expiry" name="tracks_expiry">
                    <option value="0">Not required</option>
                    <option value="1" @selected($requiresExpiry)>Required</option>
                </select>
            </x-modal-field>
            <x-modal-field prefix="new-material" label="Description (optional)" name="description" class="sm:col-span-2">
                <textarea class="field" id="new-material-description" name="description" rows="2" maxlength="2000"></textarea>
            </x-modal-field>
            <x-modal-field prefix="new-material" label="Status" name="status" hint="Only active materials can be used in a BOM.">
                <select class="field" id="new-material-status" name="status">
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}">{{ $status->label() }}</option>
                    @endforeach
                </select>
            </x-modal-field>
        </div>

        <div class="flex justify-end gap-2 border-t border-line bg-canvas/60 px-4 py-3 sm:px-6">
            <button type="button" class="btn" data-modal-close>Cancel</button>
            <button class="btn btn-primary">Save Material</button>
        </div>
    </form>
</dialog>
