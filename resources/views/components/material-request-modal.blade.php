{{-- Must stay outside the BOM form: it contains a form of its own, sent by resources/js/bom-stock.js. --}}
<dialog data-request-modal aria-labelledby="request-modal-title" class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-2xl overflow-hidden rounded-xl border border-line bg-surface p-0 text-ink shadow-lg backdrop:bg-slate-900/50">
    <form method="POST" action="{{ route('material-requests.store') }}" class="flex max-h-[calc(100dvh-2rem)] flex-col" novalidate>
        @csrf
        <input type="hidden" name="item_id">
        <input type="hidden" name="bom_id" value="{{ $bomId }}">
        <input type="hidden" name="status" value="pending">
        <div class="flex items-start justify-between gap-4 border-b border-line px-4 py-3 sm:px-6">
            <div>
                <h2 id="request-modal-title" class="text-lg font-semibold">Create Material Request</h2>
                <p class="text-sm text-muted">Sent to the store. Stock changes only when the material is received.</p>
            </div>
            <button type="button" class="cursor-pointer rounded-lg p-2 text-muted hover:bg-canvas hover:text-ink focus-visible:outline-2 focus-visible:outline-accent" data-modal-close><x-icon name="x" /><span class="sr-only">Close</span></button>
        </div>

        <div class="grid min-h-0 gap-4 overflow-y-auto p-4 sm:grid-cols-2 sm:px-6">
            <p class="rounded-lg border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger empty:hidden sm:col-span-2" role="alert" data-modal-error></p>
            <dl class="grid gap-x-4 gap-y-2 text-sm sm:col-span-2 sm:grid-cols-3">
                <div><dt class="text-muted">Material</dt><dd class="font-medium" data-request="item"></dd></div>
                <div><dt class="text-muted">Accepted stock</dt><dd class="font-medium" data-request="usable"></dd></div>
                <div><dt class="text-muted">Shortage</dt><dd class="font-medium" data-request="shortage"></dd></div>
            </dl>
            <x-modal-field prefix="new-request" label="Required quantity" name="required_quantity" required>
                <input class="field" id="new-request-required_quantity" name="required_quantity" inputmode="decimal" autocomplete="off" required>
            </x-modal-field>
            <x-modal-field prefix="new-request" label="Required date" name="required_date" required>
                <input class="field" id="new-request-required_date" type="date" name="required_date" min="{{ today()->toDateString() }}" required>
            </x-modal-field>
            <x-modal-field prefix="new-request" label="Reason" name="reason" required class="sm:col-span-2">
                <textarea class="field" id="new-request-reason" name="reason" rows="2" maxlength="1000" required></textarea>
            </x-modal-field>
            @if ($bomId === null)
                <p class="text-xs text-muted sm:col-span-2">@term('This BOM is not saved yet, so the request will not be linked to it.')</p>
            @endif
        </div>

        <div class="flex justify-end gap-2 border-t border-line bg-canvas/60 px-4 py-3 sm:px-6">
            <button type="button" class="btn" data-modal-close>Cancel</button>
            <button class="btn btn-primary">Submit request</button>
        </div>
    </form>
</dialog>
