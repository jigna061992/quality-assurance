@php
    // Demo mode only. The chosen industry is a hint: the account decides which industry opens.
    $industry = \App\Models\IndustryTemplate::where('slug', session('demo_industry'))->where('is_demo_enabled', true)->first();
@endphp
<x-panel title="Demo">
    <div class="flex flex-col gap-3 p-4 text-sm">
        @if ($industry)
            <p><span class="font-medium">{{ $industry->name }}</span> accounts, all with the password <code>{{ \App\Services\IndustrySampleService::PASSWORD }}</code>:</p>
            <dl class="flex flex-col gap-1">
                @foreach (\App\Services\IndustrySampleService::emails($industry) as $role => $email)
                    <div><dt class="text-muted">{{ $role }}</dt><dd class="break-all">{{ $email }}</dd></div>
                @endforeach
            </dl>
        @endif
        <a href="{{ route('demo.industries') }}" class="btn justify-center">Choose Industry</a>
    </div>
</x-panel>
