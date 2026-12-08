<?php

namespace App\Console\Commands;

use App\Enums\PriceUnit;
use App\Enums\SourceType;
use App\Enums\StockType;
use App\Models\ImportRun;
use App\Models\Nursery;
use App\Models\Offering;
use App\Models\UnmatchedName;
use App\Support\CsvFile;
use App\Support\Season;
use App\Support\SpeciesMatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Loads hand-entered catalogs: data/offerings/<season>/<nursery-slug>.csv
 *
 * Each file replaces that nursery's offerings for that season, in one
 * transaction. Rows whose species can't be matched (or match more than one
 * species) are skipped and listed in unmatched_names for review. Offerings
 * for a nursery and season whose file was deleted are removed.
 */
class ImportOfferings extends Command
{
    protected $signature = 'import:offerings {--dir= : Folder holding the season folders (default: data/offerings/)}';

    protected $description = 'Load the hand-entered offerings CSV files into the database';

    private const COLUMNS = ['raw_name', 'scientific_name', 'stock_type', 'size_or_age', 'bundle_size', 'price', 'price_unit', 'in_stock', 'source_url', 'checked_on'];

    public function handle(): int
    {
        $dir = rtrim($this->option('dir') ?: base_path('data/offerings'), '/');
        $files = glob("$dir/*/*.csv") ?: [];

        try {
            $batches = [];
            foreach ($files as $path) {
                $batches[] = $this->readFile($path);
            }
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
            $this->error('Nothing was imported.');

            return self::FAILURE;
        }

        $matcher = new SpeciesMatcher;
        $unmatched = [];
        $total = 0;

        DB::transaction(function () use ($batches, $matcher, &$unmatched, &$total) {
            $keep = [];
            // Rebuild the review list, so names fixed since the last import (or
            // gone from the store) drop off it.
            $firstSeen = UnmatchedName::all()->mapWithKeys(fn (UnmatchedName $u) => ["$u->nursery_id|$u->raw_name" => $u->first_seen]);
            UnmatchedName::query()->delete();
            foreach ($batches as ['nursery' => $nursery, 'season' => $season, 'rows' => $rows]) {
                $keep[] = [$nursery->id, $season];
                $now = now();
                $run = ImportRun::create([
                    'nursery_id' => $nursery->id,
                    'source_type' => SourceType::Manual,
                    'started_at' => $now,
                    'rows_seen' => count($rows),
                ]);

                Offering::where('nursery_id', $nursery->id)->where('season', $season)->delete();

                $matched = 0;
                foreach ($rows as $row) {
                    $result = $matcher->match($row['raw_name'], $row['scientific_name']);
                    if ($result['species_id'] === null) {
                        UnmatchedName::updateOrCreate(['nursery_id' => $nursery->id, 'raw_name' => $row['raw_name']], [
                            'season' => $season,
                            'scientific_name' => $row['scientific_name'],
                            'source_url' => $row['source_url'],
                            'first_seen' => $firstSeen["{$nursery->id}|{$row['raw_name']}"] ?? $now,
                        ]);
                        $unmatched[] = "{$nursery->slug}: {$row['raw_name']} ({$result['reason']})";

                        continue;
                    }

                    Offering::create([
                        'nursery_id' => $nursery->id,
                        'species_id' => $result['species_id'],
                        'season' => $season,
                        'stock_type' => $row['stock_type'],
                        'size_or_age' => $row['size_or_age'] ?? '',
                        'bundle_size' => $row['bundle_size'],
                        'price' => $row['price'],
                        'price_unit' => $row['price_unit'],
                        'in_stock' => $row['in_stock'] === null ? null : $row['in_stock'] === '1',
                        'raw_name' => $row['raw_name'],
                        'source_url' => $row['source_url'],
                        'checked_on' => $row['checked_on'],
                        'imported_at' => $now,
                        'import_run_id' => $run->id,
                    ]);
                    $matched++;
                }

                $run->update(['finished_at' => now(), 'rows_matched' => $matched]);
                $total += $matched;
            }

            // Remove offerings whose CSV file no longer exists.
            Offering::query()
                ->when($keep, function ($query) use ($keep) {
                    foreach ($keep as [$nurseryId, $season]) {
                        $query->whereNot(fn ($q) => $q->where('nursery_id', $nurseryId)->where('season', $season));
                    }
                })
                ->delete();
        });

        $this->info(sprintf('Imported %d offerings from %d file(s).', $total, count($batches)));
        if ($unmatched) {
            $this->warn(count($unmatched).' row(s) matched no single species and were skipped. Add an alias to data/species_aliases.csv (or a scientific_name) and import again:');
            foreach ($unmatched as $line) {
                $this->warn("  $line");
            }
        }

        return self::SUCCESS;
    }

    /** @return array{nursery: Nursery, season: string, rows: list<array>} */
    private function readFile(string $path): array
    {
        $season = basename(dirname($path));
        $slug = basename($path, '.csv');
        $name = "$season/$slug.csv";

        if (! Season::isValid($season)) {
            throw new RuntimeException("$name: the folder name '$season' must be a season like 2026-27.");
        }
        $nursery = Nursery::where('slug', $slug)->first();
        if (! $nursery) {
            throw new RuntimeException("$name: no nursery has the slug '$slug' (see data/nurseries.csv).");
        }

        $rows = CsvFile::read($path, self::COLUMNS);
        $keys = [];
        foreach ($rows as $row) {
            $where = "$name line {$row['_line']}";
            if ($row['raw_name'] === null) {
                throw new RuntimeException("$where: raw_name is empty.");
            }
            if (StockType::tryFrom((string) $row['stock_type']) === null) {
                throw new RuntimeException("$where: stock_type '{$row['stock_type']}' isn't one of: ".implode(', ', array_column(StockType::cases(), 'value')).'.');
            }
            if ($row['price_unit'] !== null && PriceUnit::tryFrom($row['price_unit']) === null) {
                throw new RuntimeException("$where: price_unit '{$row['price_unit']}' must be each, bundle or empty.");
            }
            if ($row['price'] !== null && ! preg_match('/^\d+(\.\d{1,3})?$/', $row['price'])) {
                throw new RuntimeException("$where: price '{$row['price']}' must be a number like 41.00.");
            }
            if ($row['bundle_size'] !== null && ! ctype_digit($row['bundle_size'])) {
                throw new RuntimeException("$where: bundle_size '{$row['bundle_size']}' must be a whole number.");
            }
            if (! in_array($row['in_stock'], [null, '0', '1'], true)) {
                throw new RuntimeException("$where: in_stock must be 1, 0 or empty.");
            }
            if ($row['source_url'] !== null && ! filter_var($row['source_url'], FILTER_VALIDATE_URL)) {
                throw new RuntimeException("$where: source_url isn't a valid URL.");
            }
            if ($row['checked_on'] !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $row['checked_on'])) {
                throw new RuntimeException("$where: checked_on must look like 2026-12-07.");
            }
            $key = implode('|', [$row['raw_name'], $row['stock_type'], $row['size_or_age'] ?? '', $row['bundle_size'] ?? '']);
            if (isset($keys[$key])) {
                throw new RuntimeException("$where: same raw_name, stock_type, size_or_age and bundle_size as line {$keys[$key]}.");
            }
            $keys[$key] = $row['_line'];
        }

        return ['nursery' => $nursery, 'season' => $season, 'rows' => $rows];
    }
}
