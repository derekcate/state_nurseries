@props(['title' => null, 'description' => null])
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title ? $title.' | ' : '' }}{{ config('app.name') }}</title>
        @if ($description)
            <meta name="description" content="{{ $description }}">
        @endif
        <link rel="icon" href="/favicon.ico" sizes="32x32">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-stone-50 text-stone-900 antialiased flex flex-col">
        <header class="bg-green-900 text-white">
            <div class="mx-auto flex max-w-4xl flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <a href="{{ route('home') }}" class="text-xl font-semibold tracking-tight hover:underline">{{ config('app.name') }}</a>
                    <p class="text-sm text-green-100">Tree and plant seedlings from state-run nurseries</p>
                </div>
                <div class="flex items-center gap-4">
                    <a href="{{ route('plants.index') }}" @class(['shrink-0 text-sm font-medium hover:underline', 'underline' => request()->routeIs('plants.index')])>All plants</a>
                    @unless (request()->routeIs('home', 'search'))
                        <x-search-box :compact="true" class="w-full sm:w-72" />
                    @endunless
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-4xl flex-1 px-4 py-6">
            {{ $slot }}
        </main>

        <footer class="border-t border-stone-200 bg-white text-sm text-stone-600">
            <div class="mx-auto max-w-4xl space-y-2 px-4 py-6">
                <p>This site is not affiliated with any state agency. Ordering rules, prices and stock change every season: check with the nursery before you order.</p>
                <p><a class="text-green-800 underline" href="{{ route('privacy') }}">Privacy</a>: no cookies, no tracking, just daily page counts.</p>
                @if (config('site.corrections_email'))
                    <p>See something out of date? <a class="text-green-800 underline" href="mailto:{{ config('site.corrections_email') }}?subject={{ rawurlencode('Correction for '.config('app.name')) }}">Report a correction</a>.</p>
                @endif
            </div>
        </footer>
    </body>
</html>
