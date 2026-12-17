{{ config('app.name') }}: visits from {{ $start->format('D M j') }} to {{ $end->format('D M j, Y') }}

Page views: {{ number_format($views) }} (the {{ $start->diffInDays($end) + 1 }} days before: {{ number_format($previous) }})
These count pages shown to people, not people: one visitor reading five pages counts five. Search engines and other bots aren't counted.

By day:
@foreach ($byDay as $day => $count)
  {{ \Carbon\Carbon::parse($day)->format('D M j') }}: {{ $count }}
@endforeach
@if (! $byDay)
  (none)
@endif

Most viewed pages:
@forelse ($pages as $page => $count)
  {{ $count }}  {{ $page }}
@empty
  (none)
@endforelse

Sites that sent visitors:
@forelse ($referrers as $site => $count)
  {{ $count }}  {{ $site }}
@empty
  (none, or visitors typed the address or used a bookmark)
@endforelse

Top searches:
@forelse ($searches as $term => $count)
  {{ $count }}  {{ $term }}
@empty
  (none)
@endforelse

Searches that found no plant (worth an alias or a new species):
@forelse ($empty as $term => $count)
  {{ $count }}  {{ $term }}
@empty
  (none)
@endforelse

To see this any time on the server: php8.4-cli artisan stats:report (add --days=30 for a month).
