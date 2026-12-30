<x-layouts.app :$title>
    <x-panel>
        <x-empty-state title="Coming soon" icon="layers">
            <p>{{ $description }}</p>
            <p>This page has not been built yet, so it holds no data.</p>
            <a href="{{ route('dashboard') }}" class="btn mt-4">Back to dashboard</a>
        </x-empty-state>
    </x-panel>
</x-layouts.app>
