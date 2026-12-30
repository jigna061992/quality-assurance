<x-layouts.app title="No access">
    <x-panel>
        <x-empty-state title="You don’t have access to this page" icon="shield-check">
            <p>Your role does not include this permission. Ask an administrator if you need it.</p>
            @auth
                <a href="{{ route('dashboard') }}" class="btn btn-primary mt-4">Go to dashboard</a>
            @endauth
        </x-empty-state>
    </x-panel>
</x-layouts.app>
