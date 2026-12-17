<x-layouts.app :title="$query !== '' ? 'Search: '.$query : 'Search plants'">
    <h1 class="text-2xl font-semibold">Search plants</h1>
    <x-search-box :value="$query" class="mt-4" />
    <p class="mt-2 text-sm">Or <a class="text-green-800 underline" href="{{ route('plants.index') }}">browse all plants A to Z</a>.</p>

    @if ($tooShort)
        <p class="mt-6">Type at least two letters.</p>
    @elseif ($query !== '' && $species->isEmpty())
        <p class="mt-6">No plants match “{{ $query }}”. Try the common name (“white oak”) or the scientific name (“Quercus alba”).</p>
    @elseif ($species->isNotEmpty())
        <p class="mt-6 text-stone-600">{{ $species->count() === 1 ? '1 plant matches' : $species->count().' plants match' }} “{{ $query }}”.</p>
        <x-catalog-coverage class="mt-1" />
        <x-plant-filters :filters="$filters" :action="route('search')" :query="$query" :hidden="$hidden" class="mt-4" />

        <div class="mt-6 space-y-8">
            @foreach ($species as $plant)
                <section>
                    <h2 class="text-xl font-semibold">
                        <a class="text-green-900 hover:underline" href="{{ route('plants.show', [$plant] + $filters->query()) }}">{{ Str::ucfirst($plant->common_name) }}</a>
                    </h2>
                    <p class="text-sm text-stone-600"><i>{{ $plant->scientific_name }}</i> · {{ $plant->plant_type->label() }}</p>
                    @if ($plant->offerings->isNotEmpty())
                        <x-offerings-by-nursery :offerings="$plant->offerings" :plant-in="$filters->plantIn" class="mt-3" />
                    @elseif ($plant->offerings_count > 0)
                        <p class="mt-2 text-sm">No nursery matches these filters.</p>
                    @else
                        <p class="mt-2 text-sm">None of the plant lists we have include it yet.</p>
                    @endif
                </section>
            @endforeach
        </div>
    @endif
</x-layouts.app>
