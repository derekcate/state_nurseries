@php
    $otherNames = $species->aliases
        ->reject(fn ($a) => in_array(mb_strtolower($a->name), [mb_strtolower($species->common_name), mb_strtolower($species->scientific_name)]))
        ->reject(fn ($a) => $a->kind === \App\Enums\AliasKind::Catalog)
        ->pluck('name')->unique(fn ($n) => mb_strtolower($n))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
    $about = $species->about();
    $description = Str::ucfirst($species->common_name).' ('.$species->scientific_name.')'
        .($about ? ' is '.$about : '').'. '
        .($sellerCount > 0
            ? ($sellerCount === 1 ? '1 state nursery sells' : $sellerCount.' state nurseries sell').' seedlings, with prices and stock type.'
            : 'Which state nurseries sell seedlings.');
@endphp
<x-layouts.app
    :title="'Where to buy '.$species->common_name.' seedlings'"
    :description="$description">
    <nav class="text-sm"><a class="text-green-800 underline" href="{{ route('plants.index') }}">All plants</a> · <a class="text-green-800 underline" href="{{ route('search') }}">Search plants</a></nav>
    <h1 class="mt-2 text-2xl font-semibold">{{ Str::ucfirst($species->common_name) }}</h1>
    <p class="text-stone-600"><i>{{ $species->scientific_name }}</i> · {{ $species->plant_type->label() }}</p>
    @if ($about)
        <p class="mt-3">{{ Str::ucfirst($species->common_name) }} is {{ $about }}.</p>
    @endif
    @if ($otherNames->isNotEmpty())
        <p class="mt-2 text-sm">Also called: {{ $otherNames->join(', ') }}.</p>
    @endif
    @if ($species->usdaUrl())
        <p class="mt-1 text-sm"><a class="text-green-800 underline" href="{{ $species->usdaUrl() }}" rel="noopener">USDA PLANTS profile</a> (range maps, native status)</p>
    @endif

    @if ($growsIn->isNotEmpty())
        <h2 class="mt-6 text-lg font-semibold">Where it grows</h2>
        <p class="mt-1 text-sm text-stone-700">
            USDA PLANTS records it growing wild in {{ $growsIn->count() === 1 ? '1 state' : $growsIn->count().' states' }}:
            @foreach ($growsIn as $state)<a class="text-green-800 underline" href="{{ route('states.show', $state) }}">{{ $state->name }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach
        </p>
    @endif

    <h2 class="mt-6 text-lg font-semibold">State nurseries that sell it</h2>
    <x-catalog-coverage class="mt-1" />
    @if ($sellerCount > 0)
        <x-plant-filters :filters="$filters" :action="route('plants.show', $species)" :hidden="$hidden" class="mt-4" />
    @endif
    @if ($species->offerings->isNotEmpty())
        <x-offerings-by-nursery :offerings="$species->offerings" :plant-in="$filters->plantIn" class="mt-4" />
    @elseif ($sellerCount > 0)
        <p class="mt-4">No nursery on our lists matches these filters. <a class="text-green-800 underline" href="{{ route('plants.show', $species) }}">Show all of them</a>.</p>
    @else
        <p class="mt-4">None of the plant lists we have include it yet.</p>
    @endif
</x-layouts.app>
