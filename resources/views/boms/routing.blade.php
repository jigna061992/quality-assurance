@use('App\Support\Decimal')
@php
    // After a failed submit, show exactly what was submitted, including removed rows.
    $stepRows = $errors->any() ? old('routing_steps', []) : $bom->routingSteps->map(fn ($step) => $step->formValues())->all();
@endphp
<x-layouts.app :title="'Routing of '.$bom->number()">
    <x-page-header :subtitle="$bom->product->label()" />
    <form method="POST" action="{{ route('boms.routing.update', $bom) }}" class="flex flex-col gap-6" data-bom-form>
        @csrf
        @method('PUT')
        <x-form-errors />
        @include('boms.partials.routing-section')
        <div class="flex justify-end gap-2">
            <a href="{{ route('boms.show', $bom) }}" class="btn">Cancel</a>
            <button class="btn btn-primary">Save routing</button>
        </div>
    </form>
</x-layouts.app>
