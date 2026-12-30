<dialog class="m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-xl rounded-xl border border-line bg-surface p-0 text-ink shadow-xl backdrop:bg-slate-900/50" aria-labelledby="job-title" data-job-dialog>
    <form class="flex flex-col gap-4 p-4 sm:p-6" novalidate>
        <h2 id="job-title" class="text-lg font-semibold" data-job-title></h2>
        <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm sm:grid-cols-3" data-job-details></dl>
        <p class="rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger" data-job-reason hidden></p>
        @if ($canEdit)
            <div class="grid gap-4 border-t border-line pt-4 sm:grid-cols-2" data-job-fields>
                <label class="flex flex-col gap-1 text-sm font-medium sm:col-span-2">Machine <select class="field" name="machine_id" required></select></label>
                <label class="flex flex-col gap-1 text-sm font-medium">Start <input class="field" type="datetime-local" name="start_at" required></label>
                <label class="flex flex-col gap-1 text-sm font-medium">End (optional) <input class="field" type="datetime-local" name="end_at"><span class="text-xs font-normal text-muted">Empty: calculated from the setup and run time.</span></label>
            </div>
            <p role="alert" class="text-sm text-danger" data-job-error></p>
        @endif
        <div class="flex flex-wrap justify-end gap-2">
            @if ($canEdit)
                <button type="button" class="btn mr-auto text-danger" data-job-remove>Remove from schedule</button>
            @endif
            <button type="button" class="btn" data-dialog-close>Close</button>
            @if ($canEdit)
                <button class="btn btn-primary" data-job-save>Save schedule</button>
            @endif
        </div>
    </form>
</dialog>
