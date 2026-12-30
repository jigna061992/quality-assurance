@props(['title'])
<x-layouts.base :$title>
    <main class="mx-auto flex min-h-dvh w-full max-w-md flex-col justify-center gap-6 px-4 py-10">
        <x-flash-messages />
        {{ $slot }}
    </main>
</x-layouts.base>
