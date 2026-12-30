@php
    $lines = old('items', $plan->items->map(fn ($line) => [
        ...$line->only(['parameter', 'unit', 'sample_size']),
        'type' => $line->type->value,
        'minimum' => $line->minimum === null ? null : \App\Support\Decimal::trim($line->minimum),
        'maximum' => $line->maximum === null ? null : \App\Support\Decimal::trim($line->maximum),
    ])->all()) ?: [[]];
@endphp
<x-layouts.app :title="$plan->exists ? 'Edit '.$plan->label() : 'New inspection plan'">
    <x-page-header subtitle="Submitted inspections keep the limits they were checked against, even when the plan changes later." />
    <x-form-errors class="max-w-4xl" />
    <x-masters.form :record="$plan" prefix="quality.inspection-plans">
        <x-form-field label="Product" name="item_id">
            <select class="field" id="item_id" name="item_id" required @error('item_id') aria-invalid="true" @enderror>
                <option value="">Select</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected(old('item_id', $plan->item_id) == $product->id)>{{ $product->label() }}</option>
                @endforeach
            </select>
        </x-form-field>
        <x-form-field label="Inspection stage" name="stage" hint="Incoming and in-process inspection are not part of this version.">
            <input class="field" id="stage" value="Final" disabled>
        </x-form-field>
        <x-slot:extra>
            <x-panel title="Inspection parameters" data-plan-lines>
                <x-slot:actions><button type="button" class="btn" data-add-line>Add parameter</button></x-slot:actions>
                <div class="flex flex-col divide-y divide-line" data-lines>
                    @foreach (array_values($lines) as $index => $line)
                        @include('quality.inspection-plans.line-row')
                    @endforeach
                </div>
                <p class="border-t border-line p-4 text-xs text-muted">Measured values pass from the minimum up to and including the maximum. A Yes / No check passes with Yes, so word it that way, for example “Weld is complete”.</p>
                <template>@include('quality.inspection-plans.line-row', ['index' => '__INDEX__', 'line' => []])</template>
            </x-panel>
        </x-slot:extra>
    </x-masters.form>
</x-layouts.app>
