<dialog class="m-auto w-[calc(100%-2rem)] max-w-lg rounded-xl border border-danger bg-surface p-0 text-ink shadow-xl backdrop:bg-slate-900/50" aria-labelledby="capacity-title" data-capacity-dialog>
    <div class="flex flex-col gap-4 p-4 sm:p-6">
        <h2 id="capacity-title" class="text-lg font-semibold text-danger">Does not fit in one working day</h2>
        <p class="rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger" data-capacity-text></p>
        <p class="text-sm text-muted">Nothing is saved yet. Choose another time, or let the job continue on the next working day.</p>
        <div class="flex flex-wrap justify-end gap-2">
            <button type="button" class="btn" data-dialog-close>Choose another time</button>
            <button type="button" class="btn btn-primary" data-capacity-accept>Continue on the next working day</button>
        </div>
    </div>
</dialog>
