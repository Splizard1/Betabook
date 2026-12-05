<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <script>
            try {
                if (localStorage.getItem('betabook-theme') === 'dark') {
                    document.documentElement.dataset.theme = 'dark';
                }
            } catch {
                // Use the default theme when browser storage is unavailable.
            }
        </script>
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <x-inertia::head />
    </head>
    <body>
        <x-inertia::app />
    </body>
</html>
