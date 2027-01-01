@use('App\Support\Decimal')
@php($expected = Decimal::trim($quantity))
<x-layouts.app :title="($original ? 'Correct '.$original->number() : 'Inspect '.$lot->lot_number).' of '.$lot->workOrder->number()">
    <x-page-header :subtitle="$lot->workOrder->product->label()">
        <a href="{{ $original ? route('quality.inspections.show', $original) : route('quality.pending') }}" class="btn">Back</a>
    </x-page-header>

    <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-line bg-line sm:grid-cols-3 xl:grid-cols-6">
        <div class="bg-surface px-4 py-3"><dt class="text-xs text-muted">Pieces to inspect</dt><dd class="text-xl font-semibold tabular-nums">{{ $expected }}</dd></div>
        <div class="bg-surface px-4 py-3"><dt class="text-xs text-muted">Lot</dt><dd class="pt-1 font-medium">{{ $lot->lot_number }}, {{ Decimal::trim($lot->quantity) }} produced</dd></div>
        <div class="bg-surface px-4 py-3"><dt class="text-xs text-muted">@term('Work order')</dt><dd class="pt-1 font-medium">{{ $lot->workOrder->number() }}</dd></div>
        <div class="bg-surface px-4 py-3"><dt class="text-xs text-muted">Raw material batches</dt><dd class="pt-1 font-medium">{{ $lot->materials->pluck('batch.batch_number')->unique()->join(', ') }}</dd></div>
        <div class="bg-surface px-4 py-3"><dt class="text-xs text-muted">Inspection plan</dt><dd class="pt-1 font-medium">{{ $plan?->label() ?? 'None' }}</dd></div>
        <div class="bg-surface px-4 py-3"><dt class="text-xs text-muted">Inspector</dt><dd class="pt-1 font-medium">{{ auth()->user()->name }}</dd></div>
    </dl>

    @if ($plan === null)
        <p role="alert" class="rounded-lg border border-warning/30 bg-warning/10 px-4 py-3 text-sm font-medium text-warning">{{ $lot->item->label() }} has no active inspection plan. A Quality Manager has to create or activate one before this lot can be inspected.</p>
    @else
        <form method="POST" enctype="multipart/form-data" action="{{ $original ? route('quality.inspections.correct.store', $original) : route('quality.inspect.store', $lot) }}" class="flex max-w-4xl flex-col gap-6" data-inspection-form data-expected="{{ $expected }}" data-confirm="Submit this result? It cannot be changed afterwards.">
            @csrf
            <input type="hidden" name="inspection_plan_id" value="{{ $plan->id }}">
            <x-submission-key />
            <x-form-errors />

            @if ($original)
                <x-panel title="Correction">
                    <div class="flex flex-col gap-4 p-4">
                        <p class="text-sm text-muted">This records a new inspection for the same {{ $expected }} pieces. {{ $original->number() }} stays visible, and stock changes by the difference.</p>
                        <x-form-field label="Reason for the correction" name="correction_reason">
                            <textarea class="field" id="correction_reason" name="correction_reason" rows="2" maxlength="1000" required>{{ old('correction_reason') }}</textarea>
                        </x-form-field>
                    </div>
                </x-panel>
            @endif

            <x-panel title="Checks">
                <div class="flex flex-col divide-y divide-line">
                    @foreach ($plan->items as $item)
                        <fieldset class="flex flex-col gap-3 p-4" data-check data-type="{{ $item->type->value }}" data-minimum="{{ $item->minimum }}" data-maximum="{{ $item->maximum }}">
                            <legend class="contents">
                                <span class="flex flex-wrap items-center justify-between gap-2">
                                    <span><span class="font-semibold">{{ $item->parameter }}</span> <span class="text-sm text-muted">{{ $item->isMeasured() ? 'must be '.$item->limits() : 'must be Yes' }}</span></span>
                                    <span data-outcome aria-live="polite" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-muted">Not checked</span>
                                </span>
                            </legend>
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
                                @foreach (range(1, $item->samplesFor($quantity, $lot->workOrder->unit)) as $sample)
                                    @php($value = old("results.{$item->id}.".($sample - 1), $values['results'][$item->id][$sample - 1] ?? ''))
                                    <label class="flex flex-col gap-1 text-xs text-muted">
                                        Sample {{ $sample }}{{ $item->isMeasured() ? ' ('.$item->unit.')' : '' }}
                                        @if ($item->isMeasured())
                                            <input class="field tabular-nums" name="results[{{ $item->id }}][]" value="{{ $value }}" inputmode="decimal" autocomplete="off" maxlength="20" required data-sample>
                                        @else
                                            <select class="field" name="results[{{ $item->id }}][]" required data-sample>
                                                <option value="">Select</option>
                                                <option value="1" @selected((string) $value === '1')>Yes</option>
                                                <option value="0" @selected((string) $value === '0')>No</option>
                                            </select>
                                        @endif
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            </x-panel>

            <x-panel title="Decision">
                <div class="grid gap-4 p-4 sm:grid-cols-3">
                    @foreach (['accepted_quantity' => 'Accepted', 'rework_quantity' => 'Rework', 'rejected_quantity' => 'Rejected'] as $name => $label)
                        <x-form-field :label="$label" :name="$name">
                            <input class="field text-lg font-semibold tabular-nums" id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $values[$name] ?? '') }}" inputmode="decimal" autocomplete="off" placeholder="0" data-quantity>
                        </x-form-field>
                    @endforeach
                    <p class="text-sm text-muted sm:col-span-3">The three quantities must add up to {{ $expected }}. <span data-total class="font-medium" aria-live="polite"></span></p>
                    <p data-approval-hint hidden class="rounded-lg border border-warning/30 bg-warning/10 px-4 py-3 text-sm font-medium text-warning sm:col-span-3">A check failed. Accepting pieces will need the approval of the Quality Manager before they enter stock.</p>
                    <x-form-field label="Rework goes to" name="rework_step_id" hint="Only when there is a rework quantity. Reworked pieces are inspected again." class="sm:col-span-3">
                        <select class="field" id="rework_step_id" name="rework_step_id">
                            <option value="">Select</option>
                            @foreach ($lot->workOrder->steps as $step)
                                <option value="{{ $step->id }}" @selected(old('rework_step_id', $values['rework_step_id'] ?? null) == $step->id)>{{ $step->label() }}</option>
                            @endforeach
                        </select>
                    </x-form-field>
                </div>
            </x-panel>

            <x-panel title="Defects of the rejected pieces">
                <div class="flex flex-col divide-y divide-line">
                    @foreach (range(0, max(2, count($values['defects'] ?? []) - 1)) as $index)
                        @php($row = $values['defects'][$index] ?? [])
                        <div class="grid gap-4 p-4 sm:grid-cols-[2fr_1fr_3fr]">
                            <x-form-field label="Defect" :name="'defects.'.$index.'.defect_id'" :for="'defect-'.$index">
                                <select class="field" id="defect-{{ $index }}" name="defects[{{ $index }}][defect_id]">
                                    <option value="">Select</option>
                                    @foreach ($defects as $defect)
                                        <option value="{{ $defect->id }}" @selected(old("defects.{$index}.defect_id", $row['defect_id'] ?? null) == $defect->id)>{{ $defect->label() }} ({{ $defect->process?->name ?? 'General' }})</option>
                                    @endforeach
                                </select>
                            </x-form-field>
                            <x-form-field label="Rejected" :name="'defects.'.$index.'.quantity'" :for="'defect-quantity-'.$index">
                                <input class="field" id="defect-quantity-{{ $index }}" name="defects[{{ $index }}][quantity]" value="{{ old("defects.{$index}.quantity", $row['quantity'] ?? '') }}" inputmode="decimal" autocomplete="off">
                            </x-form-field>
                            <x-form-field label="Rejection reason" :name="'defects.'.$index.'.reason'" :for="'defect-reason-'.$index">
                                <input class="field" id="defect-reason-{{ $index }}" name="defects[{{ $index }}][reason]" value="{{ old("defects.{$index}.reason", $row['reason'] ?? '') }}" maxlength="1000">
                            </x-form-field>
                        </div>
                    @endforeach
                </div>
            </x-panel>

            <x-panel title="Evidence and notes">
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <x-form-field label="Photo (optional)" name="photo" :hint="$errors->any() ? 'Choose the photo again: the browser does not keep it after an error.' : 'JPG, PNG or WebP. Large photos are made smaller.'">
                        <input class="field" id="photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-photo>
                    </x-form-field>
                    <x-form-field label="Inspection date and time" name="inspected_at">
                        <input class="field" id="inspected_at" type="datetime-local" name="inspected_at" value="{{ old('inspected_at') }}" required data-local-now>
                    </x-form-field>
                    <x-custom-fields module="quality" :values="$values['custom_values'] ?? null" />
                    <x-form-field label="Notes (optional)" name="notes" class="sm:col-span-2">
                        <textarea class="field" id="notes" name="notes" rows="2" maxlength="1000">{{ old('notes', $values['notes'] ?? '') }}</textarea>
                    </x-form-field>
                </div>
            </x-panel>
            <div class="flex justify-end"><button class="btn btn-primary">{{ $original ? 'Submit correction' : 'Submit result' }}</button></div>
        </form>
    @endif
</x-layouts.app>
