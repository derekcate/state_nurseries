@props(['nursery', 'showState' => false])
<article class="rounded-lg border border-stone-200 bg-white p-4 shadow-sm">
    <h3 class="text-lg font-semibold">
        <a class="text-green-900 hover:underline" href="{{ route('nurseries.show', $nursery) }}">{{ $nursery->name }}</a>
    </h3>
    <p class="text-sm text-stone-600">
        {{ $nursery->operator }}@if ($showState) · {{ $nursery->state->name }}@endif
    </p>
    <x-badges :nursery="$nursery" />
    @if ($nursery->ordering_season)
        <p class="mt-2 text-sm">{{ $nursery->ordering_season }}.</p>
    @endif
    @if ($nursery->store_url)
        <a href="{{ $nursery->store_url }}" rel="noopener" class="mt-3 inline-block rounded-md bg-green-800 px-4 py-2 text-sm font-medium text-white hover:bg-green-900">
            {{ $nursery->sales_mode === \App\Enums\SalesMode::OnlineStore ? 'Go to the store' : 'How to order' }}
        </a>
        <x-link-warning :check="$nursery->brokenLink('store')" class="mt-2" />
    @endif
</article>
