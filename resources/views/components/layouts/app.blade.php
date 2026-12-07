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
                @unless (request()->routeIs('home', 'search'))
                    <x-search-box :compact="true" class="sm:w-72" />
                @endunless
            </div>
        </header>

        <main class="mx-auto w-full max-w-4xl flex-1 px-4 py-6">
            {{ $slot }}
        </main>

        <footer class="border-t border-stone-200 bg-white text-sm text-stone-600">
            <div class="mx-auto max-w-4xl space-y-2 px-4 py-6">
                <p>This site is not affiliated with any state agency. Ordering rules, prices and stock change every season: check with the nursery before you order.</p>
                @if (config('site.corrections_email'))
                    <p>See something out of date? <a class="text-green-800 underline" href="mailto:{{ config('site.corrections_email') }}?subject={{ rawurlencode('Correction for '.config('app.name')) }}">Report a correction</a>.</p>
                @endif
            </div>
        </footer>
    </body>
</html>
