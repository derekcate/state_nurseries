@props(['nursery'])
@if ($nursery->badges())
    <ul class="mt-2 flex flex-wrap gap-2">
        @foreach ($nursery->badges() as $badge)
            <li class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-900">{{ $badge }}</li>
        @endforeach
    </ul>
@endif
