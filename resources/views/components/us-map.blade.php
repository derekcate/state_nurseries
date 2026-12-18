@props(['states'])
@php
    // A tile map: one equal square per state, placed roughly where it sits
    // (column, row on an 11 by 8 grid), so small states are easy to tap.
    $tiles = [
        'AK' => [0, 0], 'ME' => [10, 0],
        'VT' => [9, 1], 'NH' => [10, 1],
        'WA' => [0, 2], 'ID' => [1, 2], 'MT' => [2, 2], 'ND' => [3, 2], 'MN' => [4, 2], 'IL' => [5, 2], 'WI' => [6, 2], 'MI' => [7, 2], 'NY' => [8, 2], 'RI' => [9, 2], 'MA' => [10, 2],
        'OR' => [0, 3], 'NV' => [1, 3], 'WY' => [2, 3], 'SD' => [3, 3], 'IA' => [4, 3], 'IN' => [5, 3], 'OH' => [6, 3], 'PA' => [7, 3], 'NJ' => [8, 3], 'CT' => [9, 3],
        'CA' => [0, 4], 'UT' => [1, 4], 'CO' => [2, 4], 'NE' => [3, 4], 'MO' => [4, 4], 'KY' => [5, 4], 'WV' => [6, 4], 'VA' => [7, 4], 'MD' => [8, 4], 'DE' => [9, 4],
        'AZ' => [1, 5], 'NM' => [2, 5], 'KS' => [3, 5], 'AR' => [4, 5], 'TN' => [5, 5], 'NC' => [6, 5], 'SC' => [7, 5],
        'OK' => [3, 6], 'LA' => [4, 6], 'MS' => [5, 6], 'AL' => [6, 6], 'GA' => [7, 6],
        'HI' => [0, 7], 'TX' => [3, 7], 'FL' => [8, 7],
    ];
    $colors = [
        'has_nursery' => 'bg-green-800 text-white hover:bg-green-700',
        'state_linked' => 'bg-amber-200 text-amber-950 hover:bg-amber-300',
        'district' => 'bg-teal-200 text-teal-950 hover:bg-teal-300',
        'none' => 'bg-stone-200 text-stone-600 hover:bg-stone-300',
    ];
@endphp
<nav aria-label="Map of states" {{ $attributes->class(['w-full max-w-xl']) }}>
    <div class="grid grid-cols-11 gap-0.5 sm:gap-1">
        @foreach ($states as $state)
            @isset($tiles[$state->code])
                <a href="{{ route('states.show', $state) }}"
                   title="{{ $state->name }}: {{ $state->listingLabel() }}"
                   aria-label="{{ $state->name }}: {{ $state->listingLabel() }}"
                   style="grid-column: {{ $tiles[$state->code][0] + 1 }}; grid-row: {{ $tiles[$state->code][1] + 1 }}"
                   @class(['flex aspect-square items-center justify-center rounded-sm text-[0.65rem] font-semibold sm:rounded sm:text-xs', $colors[$state->listing()]])>{{ $state->code }}</a>
            @endisset
        @endforeach
    </div>
    <ul class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-stone-700">
        @foreach (\App\Models\State::LISTINGS as $listing => $label)
            <li class="flex items-center gap-1.5"><span @class(['inline-block h-3 w-3 rounded-sm', explode(' ', $colors[$listing])[0]])></span>{{ $label }}</li>
        @endforeach
    </ul>
</nav>
