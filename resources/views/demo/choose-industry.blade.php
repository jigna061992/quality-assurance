<x-layouts.app title="Choose Industry">
    @guest
        <x-auth-heading title="Choose Industry" />
        <p class="text-center text-sm text-muted">Loads the template with a complete sample order. Then sign in with a demo account of that industry.</p>
    @else
        <x-page-header subtitle="Your account belongs to one industry. To see another one, sign out and choose it on the sign-in page." />
    @endguest

    <div @class(['grid gap-4', 'sm:grid-cols-2 xl:grid-cols-3' => auth()->check()])>
        @foreach ($industries as $industry)
            @php($product = $industry->setting('sample.product'))
            <x-panel :title="$industry->name">
                <div class="flex flex-col gap-3 p-4 text-sm">
                    <p class="text-muted">{{ $industry->description }}</p>
                    @if ($product)
                        <p><span class="text-muted">Sample product:</span> {{ $product['name'] }} ({{ $product['unit'] }})</p>
                        <p><span class="text-muted">Processes:</span> {{ collect($industry->setting('sample.bom.steps'))->keys()->map(fn ($code) => $industry->setting("sample.processes.{$code}.name"))->join(', ') }}</p>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('demo.choose', $industry) }}">
                            @csrf
                            <button class="btn btn-primary">{{ auth()->check() ? 'Load sample data' : 'Choose '.$industry->name }}</button>
                        </form>
                        @can('demo.reset')
                            @if ($industry->is_demo_enabled)
                                <form method="POST" action="{{ route('demo.reset') }}" data-confirm="Reset the {{ $industry->name }} demo? Everything entered in this industry is deleted and the original sample order comes back. Users and roles are kept.">
                                    @csrf
                                    <button class="btn text-danger">Reset Demo</button>
                                </form>
                            @endif
                        @endcan
                    </div>
                    @unless ($industry->is_demo_enabled)
                        <p class="text-muted">This industry holds real data, so sample data is not loaded and it cannot be reset.</p>
                    @endunless
                </div>
            </x-panel>
        @endforeach
    </div>

    @guest
        <p class="text-center text-sm"><a href="{{ route('login') }}" class="font-medium text-accent hover:underline">Back to sign in</a></p>
    @endguest
</x-layouts.app>
