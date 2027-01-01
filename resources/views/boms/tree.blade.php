<x-layouts.app :title="$bom->number().' tree'">
    <x-page-header subtitle="Direct components only. Subassemblies link to their own BOM.">
        <a href="{{ route('boms.show', $bom) }}" class="btn">@term('BOM details')</a>
    </x-page-header>

    <x-panel class="overflow-x-auto p-4">
        <ul>@include('boms.partials.tree-node', ['node' => $tree, 'isRoot' => true])</ul>
    </x-panel>
</x-layouts.app>
