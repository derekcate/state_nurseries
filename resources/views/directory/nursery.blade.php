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
                <dd class="sm:col-span-2 break-all"><a class="text-green-800 underline" href="{{ $nursery->info_url }}" rel="noopener">{{ $nursery->info_url }}</a></dd>
            </div>
        @endif
    </dl>

    @if ($nursery->last_verified)
        <p class="mt-4 text-sm text-stone-500">Last verified {{ $nursery->last_verified->format('F j, Y') }}.</p>
    @endif
</x-layouts.app>
