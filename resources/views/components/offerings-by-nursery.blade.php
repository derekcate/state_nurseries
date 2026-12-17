@props(['offerings', 'plantIn' => null])
<div {{ $attributes->class(['space-y-3']) }}>
    @foreach ($offerings->groupBy('nursery_id') as $rows)
        @php $nursery = $rows->first()->nursery; @endphp
        <article class="rounded-lg border border-stone-200 bg-white p-4 shadow-sm">
            <h3 class="font-semibold">
                <a class="text-green-900 hover:underline" href="{{ route('nurseries.show', $nursery) }}">{{ $nursery->name }}</a>
                <span class="whitespace-nowrap font-normal text-stone-600">· {{ $nursery->state->name }}</span>
            </h3>
            <x-badges :nursery="$nursery" />
            @if ($plantIn && $nursery->sellsFor($plantIn->code) === null)
                <p class="mt-2 text-sm text-amber-900">This nursery doesn't say whether it sells for planting in {{ $plantIn->name }}. Ask before you order.</p>
            @endif
            <ul class="mt-3 divide-y divide-stone-100 text-sm">
                @foreach ($rows as $offering)
                    <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2">
                        <span>
                            @if ($offering->source_url)
                                <a class="text-green-800 underline" href="{{ $offering->source_url }}" rel="noopener">{{ $offering->raw_name }}</a>
                            @else
                                {{ $offering->raw_name }}
                            @endif
                            <span class="block text-stone-600">
                                {{ $offering->stock_type->label() }}@if ($offering->size_or_age !== ''), {{ $offering->size_or_age }}@endif
                                @if ($offering->priceLabel()) · {{ $offering->priceLabel() }}@endif
                            </span>
                        </span>
                        <span class="text-xs">
                            @if ($offering->in_stock === false)
                                <span class="rounded-full bg-stone-200 px-2 py-0.5 text-stone-700">Sold out</span>
                            @elseif ($offering->in_stock === true)
                                <span class="rounded-full bg-green-100 px-2 py-0.5 text-green-900">Available</span>
                            @endif
                            @unless ($offering->isCurrentSeason())
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-amber-900">{{ $offering->season }} catalog</span>
                            @endunless
                        </span>
                    </li>
                @endforeach
            </ul>
            <p class="mt-2 text-xs text-stone-500">From the {{ $rows->first()->season }} catalog{{ $rows->max('checked_on') ? ', checked '.$rows->max('checked_on')->format('F j, Y') : '' }}.</p>
        </article>
    @endforeach
</div>
