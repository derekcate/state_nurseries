<?php

namespace App\Console\Commands;

use App\Catalog\FetchException;
use App\Catalog\PoliteClient;
use App\Support\CsvFile;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Reads USDA PLANTS for every species in data/species.csv that has a symbol
 * and writes data/usda_plants.csv: USDA's scientific name, native status,
 * growth habit and the states it grows in. import:species loads that file
 * onto the plant pages.
 *
 * Laptop only, like catalog:fetch: run it, `git diff data/`, commit, deploy.
 * Two requests per plant (profile, then state list), through PoliteClient.
 */
class FetchUsda extends Command
{
    protected $signature = 'usda:fetch
        {symbol?* : Only these USDA symbols (default: every species with one)}
        {--cached : Reuse answers fetched in the last day}
        {--dir= : Folder holding species.csv, states.csv and usda_plants.csv (default: data/)}';

    protected $description = 'Read native status and state distribution from USDA PLANTS into data/usda_plants.csv';

    public const COLUMNS = ['usda_symbol', 'usda_name', 'native', 'growth_habits', 'states', 'checked_on'];

    private const API = 'https://plantsservices.sc.egov.usda.gov/api/';

    /** Regions shown on plant pages; USDA also lists Puerto Rico, Canada and others. */
    private const REGIONS = ['L48', 'AK', 'HI'];

    public function handle(): int
    {
        $dir = rtrim($this->option('dir') ?: base_path('data'), '/');
        $path = "$dir/usda_plants.csv";
        try {
            $species = CsvFile::read("$dir/species.csv", ['scientific_name', 'usda_symbol']);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $stateCodes = collect(CsvFile::read("$dir/states.csv", ['code', 'name']))
            ->mapWithKeys(fn ($s) => [$s['name'] => $s['code']]);

        // Keep earlier rows, so fetching a few symbols doesn't drop the rest.
        $rows = is_file($path) ? collect(CsvFile::read($path, self::COLUMNS))->keyBy('usda_symbol')->map(fn ($r) => array_intersect_key($r, array_flip(self::COLUMNS)))->all() : [];
        $wanted = array_map('strtoupper', $this->argument('symbol'));
        $todo = collect($species)->filter(fn ($s) => $s['usda_symbol'] !== null && (! $wanted || in_array($s['usda_symbol'], $wanted, true)));

        $http = new PoliteClient($this->option('cached') ? storage_path('app/catalog-cache') : null);
        $problems = [];
        $bar = $this->output->createProgressBar($todo->count());
        foreach ($todo as $s) {
            $symbol = $s['usda_symbol'];
            try {
                $profile = $http->json(self::API.'PlantProfile', ['symbol' => $symbol]);
                if (empty($profile['Id'])) {
                    $problems[] = "$symbol ({$s['scientific_name']}): USDA has no plant with this symbol.";
                    $bar->advance();

                    continue;
                }
                $name = trim(strip_tags($profile['ScientificName'] ?? ''));
                if (($profile['AcceptedId'] ?? null) !== $profile['Id']) {
                    $problems[] = "$symbol ({$s['scientific_name']}): USDA treats this symbol as an older name. Look up the accepted one.";
                }
                if (! $this->sameName($s['scientific_name'], $name)) {
                    $problems[] = "$symbol: species.csv says {$s['scientific_name']}, USDA says $name.";
                }

                $csv = $http->post(self::API.'PlantProfile/getDownloadDistributionDocumentation', ['MasterId' => $profile['Id']])->body();
                $states = [];
                foreach (array_slice(explode("\n", $csv), 2) as $line) {
                    $cells = str_getcsv(trim($line), escape: '');
                    // Symbol, Country, State, State FIP, County, County FIP: state rows have no county.
                    if (count($cells) >= 5 && $cells[1] === 'United States' && $cells[4] === '' && isset($stateCodes[$cells[2]])) {
                        $states[$stateCodes[$cells[2]]] = true;
                    }
                }
                ksort($states);

                $native = collect($profile['NativeStatuses'] ?? [])
                    ->filter(fn ($n) => in_array($n['Region'], self::REGIONS, true))
                    ->map(fn ($n) => $n['Region'].':'.$n['Status'])
                    ->implode(' ');

                $rows[$symbol] = [
                    'usda_symbol' => $symbol,
                    'usda_name' => $name,
                    'native' => $native,
                    'growth_habits' => implode('; ', $profile['GrowthHabits'] ?? []),
                    'states' => implode(' ', array_keys($states)),
                    'checked_on' => now()->toDateString(),
                ];
            } catch (FetchException $e) {
                $problems[] = "$symbol: {$e->getMessage()}";
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();

        // Drop symbols no longer in species.csv.
        $current = collect($species)->pluck('usda_symbol')->filter()->flip();
        $rows = array_intersect_key($rows, $current->all());
        ksort($rows);
        $this->write($path, $rows);

        $this->info(sprintf('Wrote %d plants to usda_plants.csv with %d web request(s).', count($rows), $http->requests));
        foreach ($problems as $problem) {
            $this->warn($problem);
        }

        return self::SUCCESS;
    }

    /** Same genus and species epithet ("Sambucus nigra ssp. canadensis" vs USDA's form with authors). */
    private function sameName(string $ours, string $usda): bool
    {
        $words = fn (string $n) => array_values(array_filter(
            preg_split('/\s+/', strtolower(str_replace('×', 'x ', $n))),
            fn ($w) => preg_match('/^[a-z-]+$/', $w) && ! in_array($w, ['x', 'ssp', 'var', 'l'], true),
        ));
        $a = $words($ours);
        $b = $words($usda);

        return ($a[0] ?? null) === ($b[0] ?? null) && ($a[1] ?? null) === ($b[1] ?? null);
    }

    private function write(string $path, array $rows): void
    {
        $line = fn (array $cells) => implode(',', array_map(
            fn (?string $cell) => preg_match('/[",\r\n]/', (string) $cell) ? '"'.str_replace('"', '""', $cell).'"' : (string) $cell,
            $cells,
        ))."\n";
        $csv = $line(self::COLUMNS);
        foreach ($rows as $row) {
            $csv .= $line(array_map(fn ($c) => $row[$c] ?? '', self::COLUMNS));
        }
        file_put_contents("$path.tmp", $csv);
        rename("$path.tmp", $path);
    }
}
