@props(['title'])
{{-- Document shell shared by the dashboard and guest layouts. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@term($title) · Production &amp; Quality</title>
        {{ $head ?? '' }}
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-dvh bg-canvas font-sans text-ink antialiased">
        {{ $slot }}
    </body>
</html>
