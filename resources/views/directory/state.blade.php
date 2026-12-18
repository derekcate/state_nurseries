<x-layouts.app :title="$state->name.' state tree nurseries'" :description="'Where to buy tree seedlings from state-run nurseries in '.$state->name.'.'">
    <nav class="text-sm"><a class="text-green-800 underline" href="{{ route('home') }}">All states</a></nav>
    <h1 class="mt-2 text-2xl font-semibold">{{ $state->name }}</h1>
    <p class="text-stone-600">{{ $state->status->label() }}@if ($state->listing() === 'district') · <a class="text-green-800 underline" href="#district-sales">conservation district sales</a>@endif</p>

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

    @if ($state->district_sales_url)
        <h2 id="district-sales" class="mt-6 text-lg font-semibold">Conservation district sales</h2>
        <div class="mt-3 rounded-lg border border-stone-200 bg-white p-4 shadow-sm">
            <p>{{ $state->district_sales_note }}</p>
            <p class="mt-2"><a class="text-green-800 underline" href="{{ $state->district_sales_url }}" rel="noopener">Find a district sale near you</a></p>
            @if ($check = $state->brokenLink())
                <x-link-warning :check="$check" owner="district association" />
            @endif
            <p class="mt-3 text-sm text-stone-600">District sales are run locally, not by the state: dates, prices and rules vary, and their plants aren't in our plant search.</p>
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
