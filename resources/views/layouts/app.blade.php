<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ config('app.name', 'Betabook') }}</title>
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-paper font-sans text-ink antialiased dark:bg-gray-950 dark:text-gray-100">
        <a href="#main-content" class="sr-only rounded-lg bg-white p-3 text-emerald-800 focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50">Skip to content</a>
        @include('layouts.navigation')
        @isset($header)
            <header class="border-b border-gray-200/70 bg-white/60 dark:border-gray-800 dark:bg-gray-900/60">
                <div class="mx-auto max-w-7xl px-4 py-7 sm:px-6 lg:px-8">{{ $header }}</div>
            </header>
        @endisset
        @if (session('success'))
            <div role="status" class="mx-auto mt-5 max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200"><x-app-icon name="check" class="size-4" />{{ session('success') }}</div>
            </div>
        @endif
        <main id="main-content">{{ $slot }}</main>
    </body>
</html>
