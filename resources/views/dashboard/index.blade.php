<x-layouts.app title="Manufacturing Overview">
    <div class="flex flex-col gap-1">
        <h2 class="text-2xl font-semibold text-balance">Welcome Back, {{ auth()->user()->name }}</h2>
        <p class="text-sm text-muted">Production &amp; Quality Management Overview</p>
    </div>

    @include('dashboard.partials.kpi-cards')

    @can('work_orders.view')
        @include('dashboard.partials.workflow')
    @endcan

    @if ($products !== null)
        @include('dashboard.partials.products')
    @endif

    @can('work_orders.view_progress')
        @include('dashboard.partials.production')
    @endcan

    <div class="grid items-start gap-6 lg:grid-cols-2 xl:grid-cols-3">
        @if ($machineCounts !== null)
            @include('dashboard.partials.planning')
        @endif
        @can('quality.view')
            @include('dashboard.partials.quality')
        @endcan
        @if ($activities !== null)
            @include('dashboard.partials.activities')
        @endif
    </div>

    @env(['local', 'testing'])
        @can('work_orders.view')
            @include('dashboard.partials.demo-example')
        @endcan
    @endenv
</x-layouts.app>
