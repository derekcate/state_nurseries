<x-layouts.app :description="'Find state-run tree and plant nurseries in all 50 states: online stores, order forms, and who can buy.'">
    <h1 class="text-2xl font-semibold">Find seedlings from state tree nurseries</h1>
    <p class="mt-2 text-stone-700">Search for a plant to see which state nurseries sell it.</p>
    <x-search-box class="mt-4" />
    <p class="mt-2 text-sm">Or <a class="text-green-800 underline" href="{{ route('plants.index') }}">browse all plants A to Z</a>.</p>
    <x-catalog-coverage class="mt-2" />

    <h2 class="mt-10 text-xl font-semibold">State by state</h2>
    <p class="mt-1 text-stone-700">
        {{ $counts['has_nursery'] }} states run a nursery that sells seedlings to the public or to landowners.
        {{ $counts['state_linked'] }} more point buyers to another option, and {{ $counts['none'] }} have none.
        @if ($districtCount > 0)
            In {{ $districtCount }} of those {{ $counts['none'] }}, local conservation districts hold tree sales.
        @endif
        Pick a state to see where to buy.
    </p>

    <x-us-map :states="$states" class="mt-6" />

    <ul class="mt-6 grid grid-cols-1 gap-2 sm:grid-cols-2 md:grid-cols-3">
        @foreach ($states as $state)
            <li>
                <a href="{{ route('states.show', $state) }}" class="flex items-baseline justify-between rounded-md border border-stone-200 bg-white px-3 py-2 hover:border-green-700">
                    <span class="font-medium">{{ $state->name }}</span>
                    <span @class([
                        'text-xs',
                        'text-green-800' => $state->listing() === 'has_nursery',
                        'text-amber-800' => $state->listing() === 'state_linked',
                        'text-teal-800' => $state->listing() === 'district',
                        'text-stone-500' => $state->listing() === 'none',
                    ])>{{ $state->listingLabel(short: true) }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</x-layouts.app>
