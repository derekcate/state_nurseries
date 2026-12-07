@php
    $withCatalogs = \App\Models\Nursery::whereHas('offerings')->with('state')->get()->sortBy(fn ($n) => $n->state->name);
    $total = \App\Models\Nursery::count();
@endphp
<p {{ $attributes->class(['text-sm text-stone-600']) }}>
    Plant lists are in for {{ $withCatalogs->count() }} of {{ $total }} state nurseries so far
    @if ($withCatalogs->isNotEmpty())
        ({{ $withCatalogs->map(fn ($n) => $n->state->name)->unique()->join(', ', ' and ') }})@endif.
    Others may sell this plant too: check the <a class="text-green-800 underline" href="{{ route('home') }}">state pages</a>.
</p>
