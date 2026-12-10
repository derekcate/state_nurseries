@php
    $otherNames = $species->aliases
        ->reject(fn ($a) => in_array(mb_strtolower($a->name), [mb_strtolower($species->common_name), mb_strtolower($species->scientific_name)]))
        ->reject(fn ($a) => $a->kind === \App\Enums\AliasKind::Catalog)
        ->pluck('name')->unique(fn ($n) => mb_strtolower($n))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
@endphp
<x-layouts.app
    :title="'Where to buy '.$species->common_name.' seedlings'"
    :description="'State nurseries that sell '.$species->common_name.' ('.$species->scientific_name.') seedlings, with prices, stock type and season.'">
    <nav class="text-sm"><a class="text-green-800 underline" href="{{ route('plants.index') }}">All plants</a> · <a class="text-green-800 underline" href="{{ route('search') }}">Search plants</a></nav>
    <h1 class="mt-2 text-2xl font-semibold">{{ Str::ucfirst($species->common_name) }}</h1>
    <p class="text-stone-600"><i>{{ $species->scientific_name }}</i> · {{ $species->plant_type->label() }}</p>
    @if ($otherNames->isNotEmpty())
        <p class="mt-2 text-sm">Also called: {{ $otherNames->join(', ') }}.</p>
    @endif
    @if ($species->usdaUrl())
        <p class="mt-1 text-sm"><a class="text-green-800 underline" href="{{ $species->usdaUrl() }}" rel="noopener">USDA PLANTS profile</a> (range maps, native status)</p>
    @endif

    <h2 class="mt-6 text-lg font-semibold">State nurseries that sell it</h2>
    <x-catalog-coverage class="mt-1" />
    @if ($species->offerings->isNotEmpty())
        <x-offerings-by-nursery :offerings="$species->offerings" class="mt-4" />
    @else
        <p class="mt-4">None of the plant lists we have include it yet.</p>
    @endif
</x-layouts.app>
