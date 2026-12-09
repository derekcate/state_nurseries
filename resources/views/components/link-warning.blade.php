@props(['check'])
{{-- Shown when links:check found this link broken several weeks in a row. --}}
@if ($check)
    <p {{ $attributes->merge(['class' => 'text-sm text-amber-800']) }}>
        This link didn't work when we checked it on {{ $check->checked_at->format('F j, Y') }}, or the time before.
        The nursery may have moved it: if it doesn't open, search the web for the nursery's name.
    </p>
@endif
