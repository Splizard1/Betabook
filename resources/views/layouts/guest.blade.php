<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        @fonts

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <div class="min-h-screen flex flex-col sm:justify-center items-center px-4 pt-10 sm:pt-0 bg-paper dark:bg-gray-950">
            <div>
                <a href="{{ route('home') }}" class="flex items-center gap-3">
                    <span class="flex size-11 items-center justify-center rounded-2xl bg-emerald-800 text-white"><x-app-icon name="mountain" class="size-7" /></span>
                    <span class="text-3xl font-bold tracking-tight text-ink dark:text-gray-100">betabook<span class="text-emerald-600">.</span></span>
                </a>
            </div>

            <div class="w-full sm:max-w-md mt-8 mb-8 px-6 py-7 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-xs overflow-hidden rounded-2xl">
                {{ $slot }}
            </div>
        </div>
    </body>
</html>
