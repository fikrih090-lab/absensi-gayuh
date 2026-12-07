@props(['title' => 'Masuk'])

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} | {{ config('app.name') }}</title>
    <x-pwa-head />
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-dvh bg-canvas text-ink antialiased selection:bg-accent/40 selection:text-primary-dark">
    <main id="main-content">
        {{ $slot }}
    </main>

    <x-pwa-install-banner />
</body>

</html>