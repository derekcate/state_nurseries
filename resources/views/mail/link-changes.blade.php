The weekly link check found {{ count($changes) === 1 ? 'a change' : count($changes).' changes' }}:
@foreach ($changes as $item)

- {{ $item['name'] }} ({{ $item['state'] }}), {{ $item['kind'] }} link: {{ $item['change'] }}
  {{ $item['check']->url }}
@endforeach


To fix a link, change store_url or info_url in data/nurseries.csv (or district_sales_url in data/states.csv), then commit and deploy.

To see every result: ssh jat-prod, cd ~/derek/sn, php8.4-cli artisan links:report --all
