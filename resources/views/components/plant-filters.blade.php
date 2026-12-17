@props(['filters', 'action', 'query' => null, 'hidden' => 0])
@php $states = \App\Models\State::orderBy('name')->get(['code', 'name', 'slug']); @endphp
<form method="get" action="{{ $action }}" {{ $attributes->class(['rounded-lg border border-stone-200 bg-white p-3 text-sm']) }}>
    @if ($query !== null)
        <input type="hidden" name="q" value="{{ $query }}">
    @endif
    <div class="flex flex-wrap items-end gap-3">
        <label class="flex flex-col gap-1">
            <span class="font-medium">Where will you plant?</span>
            <select name="plant_in" class="rounded-md border border-stone-300 bg-white px-2 py-1.5">
                <option value="">Any state</option>
                @foreach ($states as $state)
                    <option value="{{ $state->slug }}" @selected($filters->plantIn?->code === $state->code)>{{ $state->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col gap-1">
            <span class="font-medium">Stock type</span>
            <select name="stock" class="rounded-md border border-stone-300 bg-white px-2 py-1.5">
                <option value="">Any</option>
                @foreach (\App\Enums\StockType::cases() as $type)
                    <option value="{{ $type->value }}" @selected($filters->stock === $type)>{{ $type->label() }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex items-center gap-2 py-1.5">
            <input type="checkbox" name="ships" value="1" @checked($filters->ships) class="h-4 w-4 accent-green-800">
            <span>Ships to you</span>
        </label>
        <button type="submit" class="rounded-md bg-green-800 px-3 py-1.5 font-medium text-white hover:bg-green-900">Apply</button>
        @if ($filters->active())
            <a href="{{ $action }}{{ $query !== null ? '?'.http_build_query(['q' => $query]) : '' }}" class="py-1.5 text-green-800 underline">Clear</a>
        @endif
    </div>
    @if ($hidden > 0)
        <p class="mt-2 text-stone-600">{{ $hidden === 1 ? '1 nursery is' : $hidden.' nurseries are' }} hidden by these filters.</p>
    @endif
</form>
