@php
    $plural = [
        'conifer' => 'Conifers', 'hardwood' => 'Hardwood trees', 'shrub' => 'Shrubs', 'vine' => 'Vines',
        'grass' => 'Grasses', 'forb' => 'Wildflowers', 'other' => 'Other',
    ];
    $shown = $byLetter->flatten(1)->count();
@endphp
<x-layouts.app
    :title="$type ? 'All plants: '.$plural[$type->value] : 'All plants'"
    :description="'Every tree, shrub and plant sold by the state nurseries we have plant lists for, A to Z.'">
    <h1 class="text-2xl font-semibold">All plants{{ $type ? ': '.$plural[$type->value] : '' }}</h1>
    <p class="mt-2 text-stone-700">{{ $shown }} {{ $shown === 1 ? 'plant' : 'plants' }}{{ $type ? '' : ' on the state nurseries’ plant lists' }}. Pick one to see which nurseries sell it and for how much.</p>
    <x-catalog-coverage class="mt-1" />

    <nav aria-label="Plant type" class="mt-4 flex flex-wrap gap-2 text-sm">
        <a href="{{ route('plants.index') }}" @class([
            'rounded-full border px-3 py-1',
            'border-green-800 bg-green-800 text-white' => ! $type,
            'border-stone-300 bg-white hover:border-green-700' => $type,
        ]) @if (! $type) aria-current="page" @endif>All ({{ $total }})</a>
        @foreach ($types as $value => $t)
            <a href="{{ route('plants.index', ['type' => $value]) }}" @class([
                'rounded-full border px-3 py-1',
                'border-green-800 bg-green-800 text-white' => $type === $t['type'],
                'border-stone-300 bg-white hover:border-green-700' => $type !== $t['type'],
            ]) @if ($type === $t['type']) aria-current="page" @endif>{{ $plural[$value] }} ({{ $t['count'] }})</a>
        @endforeach
    </nav>

    @if ($byLetter->count() > 1)
        <nav aria-label="Jump to letter" class="mt-4 flex flex-wrap gap-1 text-sm">
            @foreach ($byLetter->keys() as $letter)
                <a href="#letter-{{ $letter }}" class="rounded border border-stone-200 bg-white px-2 py-0.5 font-medium text-green-900 hover:border-green-700">{{ $letter }}</a>
            @endforeach
        </nav>
    @endif

    <div class="mt-6 space-y-6">
        @foreach ($byLetter as $letter => $plants)
            <section id="letter-{{ $letter }}" class="scroll-mt-4">
                <h2 class="border-b border-stone-200 pb-1 text-lg font-semibold">{{ $letter }}</h2>
                <ul class="mt-2 grid grid-cols-1 gap-x-6 gap-y-1 sm:grid-cols-2">
                    @foreach ($plants as $plant)
                        <li class="flex items-baseline justify-between gap-3 py-0.5">
                            <span class="min-w-0">
                                <a class="font-medium text-green-900 hover:underline" href="{{ route('plants.show', $plant) }}">{{ Str::ucfirst($plant->common_name) }}</a>
                                <i class="block truncate text-sm text-stone-600">{{ $plant->scientific_name }}</i>
                            </span>
                            <span class="shrink-0 text-xs text-stone-500">{{ $plant->nurseries_count }} {{ $plant->nurseries_count === 1 ? 'nursery' : 'nurseries' }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
</x-layouts.app>
