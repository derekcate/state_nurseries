<x-layouts.app :title="$state->name.' state tree nurseries'" :description="'Where to buy tree seedlings from state-run nurseries in '.$state->name.'.'">
    <nav class="text-sm"><a class="text-green-800 underline" href="{{ route('home') }}">All states</a></nav>
    <h1 class="mt-2 text-2xl font-semibold">{{ $state->name }}</h1>
    <p class="text-stone-600">{{ $state->status->label() }}</p>

    @if ($state->status_note)
        <p class="mt-4">{{ $state->status_note }}</p>
    @endif
    @if ($state->status_url)
        <p class="mt-2"><a class="text-green-800 underline" href="{{ $state->status_url }}" rel="noopener">More information</a></p>
    @endif

    @if ($state->nurseries->isNotEmpty())
        <h2 class="mt-6 text-lg font-semibold">{{ $state->nurseries->count() === 1 ? 'Nursery' : 'Nurseries' }} in {{ $state->name }}</h2>
        <div class="mt-3 space-y-4">
            @foreach ($state->nurseries as $nursery)
                <x-nursery-card :nursery="$nursery" />
            @endforeach
        </div>
    @endif

    @if ($state->servedBy->isNotEmpty())
        <h2 class="mt-6 text-lg font-semibold">Nurseries in other states that serve {{ $state->name }}</h2>
        <div class="mt-3 space-y-4">
            @foreach ($state->servedBy as $nursery)
                <x-nursery-card :nursery="$nursery" :show-state="true" />
            @endforeach
        </div>
    @endif
</x-layouts.app>
