@props(['value' => '', 'compact' => false])
<form action="{{ route('search') }}" method="get" role="search" {{ $attributes->class(['flex gap-2']) }}>
    <label for="{{ $compact ? 'q-header' : 'q' }}" class="sr-only">Plant name</label>
    <input id="{{ $compact ? 'q-header' : 'q' }}" type="search" name="q" value="{{ $value }}"
           placeholder="{{ $compact ? 'Search plants' : 'Plant name, e.g. loblolly pine or Pinus taeda' }}"
           autocomplete="off" maxlength="100"
           @class([
               'w-full min-w-0 rounded-md border px-3 text-stone-900',
               'border-green-700 bg-white py-1.5 text-sm' => $compact,
               'border-stone-300 bg-white py-2.5 text-base shadow-sm focus:border-green-700' => ! $compact,
           ])>
    <button type="submit" @class([
        'shrink-0 rounded-md font-medium',
        'bg-green-700 px-3 py-1.5 text-sm text-white hover:bg-green-600' => $compact,
        'bg-green-800 px-4 py-2.5 text-white hover:bg-green-900' => ! $compact,
    ])>Search</button>
</form>
