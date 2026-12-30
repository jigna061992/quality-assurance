<x-layouts.app title="New BOM">
    <x-page-header subtitle="Saved as a draft. Activate it once it is complete." />
    @include('boms.partials.form', ['action' => route('boms.store'), 'cancelUrl' => route('boms.index')])
</x-layouts.app>
