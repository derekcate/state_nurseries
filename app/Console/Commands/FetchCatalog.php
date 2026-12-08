<?php

namespace App\Console\Commands;

use App\Catalog\CatalogRow;
use App\Catalog\FetchException;
use App\Catalog\PoliteClient;
use App\Catalog\Source;
use App\Models\Species;
use App\Support\CsvFile;
use App\Support\Season;
use App\Support\SpeciesMatcher;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Reads nursery web stores and writes data/offerings/<season>/<slug>.csv.
 *
 * Run it on the laptop, check the changes with `git diff data/`, commit,
 * then deploy: the server loads the CSVs with import:offerings. The server
 * never reads the stores itself, so git stays the source of truth.
 */
class FetchCatalog extends Command
{
    protected $signature = 'catalog:fetch
        {nursery?* : Nursery slug(s) from data/nurseries.csv}
        {--all : Every nursery that has a reader (config/catalog.php)}
        {--force : Read stores even if they were checked recently}
        {--cached : Reuse pages fetched in the last day (for working on a reader)}
        {--dir= : Folder holding the season folders (default: data/offerings/)}';

    protected $description = 'Read nursery web stores and write their offerings CSV files';

    public function handle(): int
    {
        $sources = config('catalog.sources');
        $slugs = $this->option('all') ? array_keys($sources) : $this->argument('nursery');
        if (! $slugs) {
            $this->error('Name a nursery, or use --all. Nurseries with a reader:');
            $this->line('  '.implode("\n  ", array_keys($sources)));

            return self::FAILURE;
        }
        if ($unknown = array_diff($slugs, array_keys($sources))) {
            $this->error('No reader for: '.implode(', ', $unknown).'. See config/catalog.php.');

            return self::FAILURE;
        }
        if (Species::count() === 0) {
            $this->error('The species table is empty. Run php artisan import:species first.');

            return self::FAILURE;
        }

        $dir = rtrim($this->option('dir') ?: base_path('data/offerings'), '/').'/'.Season::current();
        $http = new PoliteClient($this->option('cached') ? storage_path('app/catalog-cache') : null);
        $matcher = new SpeciesMatcher;
        $failed = 0;
        $skipped = 0;

        foreach ($slugs as $slug) {
            $this->newLine();
            $this->line("<options=bold>$slug</>");

            $checked = $this->lastChecked("$dir/$slug.csv");
            $days = config('catalog.refresh_days');
            if ($checked && ! $this->option('force') && $checked->diffInDays($this->today(), true) < $days) {
                $this->line(sprintf('  Checked on %s; next check from %s. Skipped (use --force to read it now).',
                    $checked->toDateString(), $checked->addDays($days)->toDateString()));
                $skipped++;

                continue;
            }

            try {
                /** @var Source $source */
                $source = new $sources[$slug]($http);
                $rows = $this->check($source->rows());
            } catch (FetchException $e) {
                $this->error('  '.$e->getMessage());
                $this->line('  The existing file was left as it is.');
                $failed++;

                continue;
            }

            if (! $rows) {
                $this->warn('  The store lists no plants right now (closed for the season?). The existing file was left as it is.');

                continue;
            }

            // A store that marks every plant unavailable is usually between
            // sales, not sold out: record availability as unknown instead.
            if (collect($rows)->every(fn (CatalogRow $row) => $row->inStock === false)) {
                $rows = array_map(fn (CatalogRow $row) => $row->withInStock(null), $rows);
                $this->line('  Every plant is marked unavailable, so the sale is probably not open yet. Availability was left blank.');
            }

            $path = "$dir/$slug.csv";
            $before = is_file($path) ? count(file($path)) - 1 : 0;
            $this->write($path, $rows);
            $this->info(sprintf('  Wrote %d rows to %s (before: %d).', count($rows), str_replace(base_path().'/', '', $path), $before));

            $unmatched = [];
            foreach ($rows as $row) {
                $result = $matcher->match($row->rawName, $row->scientificName);
                if ($result['species_id'] === null) {
                    $unmatched[] = "{$row->rawName}".($row->scientificName ? " [{$row->scientificName}]" : '')." ({$result['reason']})";
                }
            }
            $unmatched = array_values(array_unique($unmatched));
            if ($unmatched) {
                $this->warn('  '.count($unmatched).' plant name(s) match no single species yet. import:offerings will skip them until species.csv or species_aliases.csv covers them:');
                foreach ($unmatched as $line) {
                    $this->warn("    $line");
                }
            }
        }

        $this->newLine();
        $this->line("Made {$http->requests} web request(s)".($skipped ? ", skipped $skipped nursery(ies) checked recently" : '').'. Review the changes with: git diff data/offerings');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('catalog.timezone'))->startOfDay();
    }

    /** The newest checked_on in an existing offerings file, if any. */
    private function lastChecked(string $path): ?CarbonImmutable
    {
        if (! is_file($path)) {
            return null;
        }
        $dates = array_filter(array_column(CsvFile::read($path), 'checked_on'));

        return $dates ? CarbonImmutable::parse(max($dates), config('catalog.timezone')) : null;
    }

    /**
     * @param  list<CatalogRow>  $rows
     * @return list<CatalogRow> sorted by name, so re-running gives small diffs
     */
    private function check(array $rows): array
    {
        $seen = [];
        foreach ($rows as $row) {
            if (isset($seen[$row->key()])) {
                throw new FetchException("Two rows are both '{$row->rawName}' ({$row->stockType->value} {$row->sizeOrAge}, bundle {$row->bundleSize}). The reader needs a fix.");
            }
            $seen[$row->key()] = true;
        }
        // Natural order, so price tiers read "10 or more, 50 or more, 250 or more".
        usort($rows, fn ($a, $b) => strnatcasecmp($a->rawName, $b->rawName)
            ?: strcmp($a->stockType->value, $b->stockType->value)
            ?: strnatcasecmp(str_replace(',', '', $a->sizeOrAge ?? ''), str_replace(',', '', $b->sizeOrAge ?? ''))
            ?: ($a->bundleSize ?? 0) <=> ($b->bundleSize ?? 0));

        return $rows;
    }

    /** @param  list<CatalogRow>  $rows */
    private function write(string $path, array $rows): void
    {
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        // Quote only cells that need it (comma, quote, line break), like a
        // spreadsheet saves CSV, so `git diff` shows only real changes.
        $line = fn (array $cells) => implode(',', array_map(
            fn (string $cell) => preg_match('/[",\r\n]/', $cell) ? '"'.str_replace('"', '""', $cell).'"' : $cell,
            $cells,
        ))."\n";
        $today = $this->today()->toDateString();
        $csv = $line(CatalogRow::COLUMNS);
        foreach ($rows as $row) {
            $csv .= $line($row->toCsv($today));
        }
        $tmp = "$path.tmp";
        file_put_contents($tmp, $csv);
        rename($tmp, $path);
    }
}
