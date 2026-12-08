@php
    // One line of species_aliases.csv, quoted only where CSV needs it.
    $csv = fn (string ...$fields) => implode(',', array_map(
        fn ($f) => preg_match('/[",\n]/', $f) ? '"'.str_replace('"', '""', $f).'"' : $f,
        $fields,
    ));
    $total = $groups->sum(fn ($items) => $items->count());
@endphp
<x-layouts.app title="Plant names to review">
    <h1 class="text-2xl font-semibold">Plant names to review</h1>
    <p class="mt-2 text-stone-600">
        Catalog names that matched no single plant, so their listings aren't on the site.
        This page only exists on the laptop: fixes go into the files under <code>data/</code>.
    </p>

    @if ($total === 0)
        <p class="mt-6 rounded border border-green-200 bg-green-50 p-4">Every catalog name matches a plant. Nothing to review.</p>
    @else
        <p class="mt-4">{{ $total === 1 ? '1 name' : $total.' names' }} from {{ $groups->count() === 1 ? '1 nursery' : $groups->count().' nurseries' }}.</p>

        <details class="mt-4 rounded border border-stone-200 bg-white p-4 text-sm">
            <summary class="cursor-pointer font-medium">How to fix a name</summary>
            <ol class="mt-2 list-decimal space-y-1 pl-5">
                <li>If one of the suggested plants is right, copy its line to the end of <code>data/species_aliases.csv</code>.</li>
                <li>If the plant isn't in the list at all, add it to <code>data/species.csv</code> (<code>scientific_name,common_name,usda_symbol,plant_type</code>, symbol from plants.usda.gov), then add the alias if the catalog spells it differently.</li>
                <li>Run <code>php artisan import:all</code> and reload this page.</li>
                <li>Check with <code>git diff data/</code>, then commit.</li>
            </ol>
        </details>

        @foreach ($groups as $nurseryName => $items)
            <section class="mt-8">
                <h2 class="text-xl font-semibold">
                    <a class="text-green-900 hover:underline" href="{{ route('nurseries.show', $items->first()['name']->nursery) }}">{{ $nurseryName }}</a>
                </h2>
                <ul class="mt-3 space-y-4">
                    @foreach ($items as $item)
                        @php($name = $item['name'])
                        <li class="rounded border border-stone-200 bg-white p-4">
                            <p class="font-medium">
                                @if ($name->source_url)
                                    <a class="text-green-900 underline" href="{{ $name->source_url }}" rel="noopener">{{ $name->raw_name }}</a>
                                @else
                                    {{ $name->raw_name }}
                                @endif
                            </p>
                            <p class="text-sm text-stone-600">
                                Latin name in the catalog: {!! $name->scientific_name ? '<i>'.e($name->scientific_name).'</i>' : 'none' !!}
                                · {{ $name->season }} · first seen {{ $name->first_seen->toDateString() }}
                            </p>

                            @if ($item['matches_now'])
                                <p class="mt-2 text-green-800">
                                    Matches {{ $species[$item['matches_now']]->common_name }} now. Run <code>php artisan import:offerings</code> to load it.
                                </p>
                            @else
                                <p class="mt-2 text-sm">
                                    @switch($item['reason'])
                                        @case('ambiguous')
                                            <strong>Ambiguous:</strong> this name belongs to more than one plant. Add the full catalog name as an alias of the right one.
                                            @break
                                        @case('Latin name disagrees')
                                            <strong>Latin name disagrees:</strong> the Latin name and the common name point to different plants.
                                            If the store's Latin name is wrong, add an override to the nursery's reader (its <code>LATIN</code> list) and fetch again.
                                            If the common name is the odd one out, add an alias.
                                            @break
                                        @default
                                            <strong>No match:</strong> no plant has this name.
                                    @endswitch
                                </p>
                                @if ($item['suggestions'])
                                    <p class="mt-3 text-sm font-medium">Closest plants, with the alias line for each:</p>
                                    <ul class="mt-1 space-y-2 text-sm">
                                        @foreach ($item['suggestions'] as $id)
                                            @php($plant = $species[$id])
                                            <li>
                                                {{ Str::ucfirst($plant->common_name) }} (<i>{{ $plant->scientific_name }}</i>)
                                                <code class="mt-0.5 block select-all overflow-x-auto rounded bg-stone-100 px-2 py-1">{{ $csv($plant->scientific_name, $item['alias'], 'catalog') }}</code>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    @endif
</x-layouts.app>
