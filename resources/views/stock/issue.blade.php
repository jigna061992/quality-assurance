@use('App\Support\Decimal')
<x-layouts.app :title="'Issue '.$item->label()">
    <x-page-header subtitle="Only accepted batches that have not expired can be issued." />

    @if ($batches->isEmpty())
        <x-panel>
            <x-empty-state title="Nothing can be issued" icon="package">This material has no accepted, unexpired stock. <a href="{{ route('stock.show', $item) }}" class="font-medium text-accent hover:underline">See its batches</a></x-empty-state>
        </x-panel>
    @else
        <form method="POST" action="{{ route('stock.issue.store', $item) }}" class="flex max-w-4xl flex-col gap-6">
            @csrf
            <x-submission-key />
            <x-panel>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <x-form-field :label="'Quantity ('.$item->unit.')'" name="quantity" :hint="Decimal::trim($item->stock_usable).' '.$item->unit.' available'">
                        <input class="field" id="quantity" name="quantity" value="{{ old('quantity') }}" inputmode="decimal" autocomplete="off" required @error('quantity') aria-invalid="true" @enderror>
                    </x-form-field>
                    <x-form-field label="Batch" name="batch_id">
                        <select class="field" id="batch_id" name="batch_id" @error('batch_id') aria-invalid="true" @enderror>
                            <option value="">Automatic, first expiry first</option>
                            @foreach ($batches as $batch)
                                <option value="{{ $batch->id }}" @selected(old('batch_id') == $batch->id)>{{ $batch->batch_number }}: {{ Decimal::trim($batch->available_quantity) }} {{ $item->unit }}{{ $batch->expiry_date ? ', expires '.$batch->expiry_date->format('d M Y') : '' }}</option>
                            @endforeach
                        </select>
                    </x-form-field>
                    <x-form-field label="Reference" name="reference" hint="For example the job or work order number.">
                        <input class="field" id="reference" name="reference" value="{{ old('reference') }}" maxlength="100" required @error('reference') aria-invalid="true" @enderror>
                    </x-form-field>
                    <x-form-field label="Date" name="entry_date">
                        <input class="field" id="entry_date" type="date" name="entry_date" value="{{ old('entry_date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required @error('entry_date') aria-invalid="true" @enderror>
                    </x-form-field>
                    <x-form-field label="Notes (optional)" name="notes" class="sm:col-span-2">
                        <textarea class="field" id="notes" name="notes" rows="2" maxlength="1000">{{ old('notes') }}</textarea>
                    </x-form-field>
                </div>
            </x-panel>
            <div class="flex justify-end gap-2">
                <a href="{{ route('stock.show', $item) }}" class="btn">Cancel</a>
                <button class="btn btn-primary">Issue Stock</button>
            </div>
        </form>
    @endif
</x-layouts.app>
