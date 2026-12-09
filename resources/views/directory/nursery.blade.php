<x-layouts.app :title="$nursery->name.', '.$nursery->state->name" :description="'How to buy seedlings from '.$nursery->name.' ('.$nursery->operator.').'">
    <nav class="text-sm">
        <a class="text-green-800 underline" href="{{ route('home') }}">All states</a> ›
        <a class="text-green-800 underline" href="{{ route('states.show', $nursery->state) }}">{{ $nursery->state->name }}</a>
    </nav>
    <h1 class="mt-2 text-2xl font-semibold">{{ $nursery->name }}</h1>
    <p class="text-stone-600">{{ $nursery->operator }}</p>
    <x-badges :nursery="$nursery" />

    @if ($nursery->store_url)
        <a href="{{ $nursery->store_url }}" rel="noopener" class="mt-4 inline-block rounded-md bg-green-800 px-4 py-2 font-medium text-white hover:bg-green-900">
            {{ $nursery->sales_mode === \App\Enums\SalesMode::OnlineStore ? 'Go to the store' : 'How to order' }}
        </a>
        <x-link-warning :check="$nursery->brokenLink('store')" class="mt-2" />
    @endif

    <dl class="mt-6 divide-y divide-stone-200 rounded-lg border border-stone-200 bg-white">
        @php
            $rows = [
                'How to order' => $nursery->sales_mode->label(),
                'Who can buy' => $nursery->eligibility,
                'Minimum order' => $nursery->min_order,
                'Ordering season' => $nursery->ordering_season,
                'Phone' => $nursery->phone,
                'Email' => $nursery->email,
                'Notes' => $nursery->notes,
            ];
        @endphp
        @foreach ($rows as $label => $value)
            @if ($value)
                <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4">
                    <dt class="text-sm font-medium text-stone-600">{{ $label }}</dt>
                    <dd class="sm:col-span-2">
                        @if ($label === 'Phone')
                            <a class="text-green-800 underline" href="tel:{{ preg_replace('/[^0-9+]/', '', $value) }}">{{ $value }}</a>
                        @elseif ($label === 'Email')
                            <a class="text-green-800 underline" href="mailto:{{ $value }}">{{ $value }}</a>
                        @else
                            {{ $value }}
                        @endif
                    </dd>
                </div>
            @endif
        @endforeach
        @if ($nursery->alsoServes->isNotEmpty())
            <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4">
                <dt class="text-sm font-medium text-stone-600">Also serves</dt>
                <dd class="sm:col-span-2">
                    @foreach ($nursery->alsoServes as $other)
                        <a class="text-green-800 underline" href="{{ route('states.show', $other) }}">{{ $other->name }}</a>@if (! $loop->last), @endif
                    @endforeach
                </dd>
            </div>
        @endif
        @if ($nursery->info_url)
            <div class="px-4 py-3 sm:grid sm:grid-cols-3 sm:gap-4">
                <dt class="text-sm font-medium text-stone-600">More information</dt>
                <dd class="sm:col-span-2 break-all"><a class="text-green-800 underline" href="{{ $nursery->info_url }}" rel="noopener">{{ $nursery->info_url }}</a>
                    <x-link-warning :check="$nursery->brokenLink('info')" class="mt-1" />
                </dd>
            </div>
        @endif
    </dl>

    @if ($offerings->isNotEmpty())
        <h2 class="mt-8 text-lg font-semibold">Plants in the {{ $offerings->first()->season }} catalog</h2>
        <p class="text-sm text-stone-600">{{ $offerings->count() }} listings{{ $offerings->max('checked_on') ? ', checked '.$offerings->max('checked_on')->format('F j, Y') : '' }}. Stock changes during the season: the store has the final word.</p>
        <ul class="mt-3 divide-y divide-stone-100 rounded-lg border border-stone-200 bg-white text-sm">
            @foreach ($offerings as $offering)
                <li class="flex flex-wrap items-baseline justify-between gap-x-4 px-4 py-2">
                    <a class="text-green-800 underline" href="{{ route('plants.show', $offering->species) }}">{{ Str::ucfirst($offering->species->common_name) }}</a>
                    <span class="text-stone-600">
                        {{ $offering->stock_type->label() }}@if ($offering->size_or_age !== ''), {{ $offering->size_or_age }}@endif
                        @if ($offering->priceLabel()) · {{ $offering->priceLabel() }}@endif
                        @if ($offering->in_stock === false) · sold out @endif
                    </span>
                </li>
            @endforeach
        </ul>
    @else
        <p class="mt-8 text-sm text-stone-600">We don't have this nursery's plant list yet. See the store for what it sells.</p>
    @endif

    @if ($nursery->last_verified)
        <p class="mt-4 text-sm text-stone-500">Last verified {{ $nursery->last_verified->format('F j, Y') }}.</p>
    @endif
</x-layouts.app>
