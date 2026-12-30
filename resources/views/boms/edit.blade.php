<x-layouts.app :title="'Edit '.$bom->number()">
    <x-page-header :subtitle="$bom->product->label()" />
    @include('boms.partials.form', ['action' => route('boms.update', $bom), 'cancelUrl' => route('boms.show', $bom)])
</x-layouts.app>
