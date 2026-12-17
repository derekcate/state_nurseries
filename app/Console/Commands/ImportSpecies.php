<?php

namespace App\Console\Commands;

use App\Enums\AliasKind;
use App\Enums\PlantType;
use App\Models\Species;
use App\Models\SpeciesAlias;
use App\Support\CsvFile;
use App\Support\SpeciesName;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Loads data/species.csv and data/species_aliases.csv.
 *
 * Every species automatically gets its common and scientific names as
 * aliases; species_aliases.csv adds the rest (other common names, older
 * scientific names, catalog spellings). Aliases are rebuilt from scratch each
 * run. Species dropped from the CSV are removed unless offerings still use them.
 *
 * data/usda_plants.csv (written by usda:fetch), if present, adds USDA's
 * native status, growth habit and states to each species by symbol.
 */
class ImportSpecies extends Command
{
    protected $signature = 'import:species {--dir= : Folder holding species.csv and species_aliases.csv (default: data/)}';

    protected $description = 'Load the species and species alias CSV files into the database';

    public function handle(): int
    {
        $dir = rtrim($this->option('dir') ?: base_path('data'), '/');

        try {
            $species = CsvFile::read("$dir/species.csv", ['scientific_name', 'common_name', 'usda_symbol', 'plant_type']);
            $aliases = CsvFile::read("$dir/species_aliases.csv", ['scientific_name', 'name', 'kind']);
            $usda = is_file("$dir/usda_plants.csv")
                ? collect(CsvFile::read("$dir/usda_plants.csv", FetchUsda::COLUMNS))->keyBy('usda_symbol')
                : collect();
            $this->validate($species, $aliases);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
            $this->error('Nothing was imported.');

            return self::FAILURE;
        }

        [$aliasCount, $kept] = DB::transaction(function () use ($species, $aliases, $usda) {
            $ids = [];
            foreach ($species as $row) {
                $model = Species::updateOrCreate(['scientific_name' => $row['scientific_name']], [
                    'common_name' => $row['common_name'],
                    'slug' => Str::slug($row['common_name']),
                    'usda_symbol' => $row['usda_symbol'],
                    'usda_native' => $usda[$row['usda_symbol']]['native'] ?? null,
                    'usda_growth' => $usda[$row['usda_symbol']]['growth_habits'] ?? null,
                    'usda_states' => $usda[$row['usda_symbol']]['states'] ?? null,
                    'plant_type' => $row['plant_type'],
                ]);
                $ids[$row['scientific_name']] = $model->id;
            }

            SpeciesAlias::query()->delete();
            $made = [];
            $count = 0;
            $add = function (int $speciesId, string $name, AliasKind $kind) use (&$made, &$count) {
                $normalized = SpeciesName::normalize($name);
                if ($normalized === '' || isset($made[$speciesId][$normalized])) {
                    return;
                }
                $made[$speciesId][$normalized] = true;
                $count++;
                SpeciesAlias::create(['species_id' => $speciesId, 'name' => $name, 'name_normalized' => $normalized, 'kind' => $kind]);
            };
            foreach ($species as $row) {
                $add($ids[$row['scientific_name']], $row['common_name'], AliasKind::Common);
                $add($ids[$row['scientific_name']], $row['scientific_name'], AliasKind::Scientific);
            }
            foreach ($aliases as $row) {
                $add($ids[$row['scientific_name']], $row['name'], AliasKind::from($row['kind']));
            }

            // Remove species no longer in the CSV, unless offerings still point at them.
            $kept = [];
            foreach (Species::whereNotIn('id', array_values($ids))->get() as $stale) {
                if ($stale->offerings()->exists()) {
                    $kept[] = $stale->scientific_name;
                } else {
                    $stale->delete();
                }
            }

            return [$count, $kept];
        });

        $this->info(sprintf('Imported %d species and %d aliases.', count($species), $aliasCount));
        foreach ($kept as $name) {
            $this->warn("Kept $name although it's no longer in species.csv: offerings still use it. Run import:offerings, then this again.");
        }

        return self::SUCCESS;
    }

    private function validate(array $species, array $aliases): void
    {
        $names = [];
        $slugs = [];
        $symbols = [];
        foreach ($species as $row) {
            $where = "species.csv line {$row['_line']}";
            foreach (['scientific_name', 'common_name', 'plant_type'] as $column) {
                if ($row[$column] === null) {
                    throw new RuntimeException("$where: $column is empty.");
                }
            }
            if (isset($names[$row['scientific_name']])) {
                throw new RuntimeException("$where: {$row['scientific_name']} is listed twice.");
            }
            $names[$row['scientific_name']] = true;

            $slug = Str::slug($row['common_name']);
            if (isset($slugs[$slug])) {
                throw new RuntimeException("$where: the common name '{$row['common_name']}' gives the same page address as line {$slugs[$slug]}. Make the common names different.");
            }
            $slugs[$slug] = $row['_line'];

            if ($row['usda_symbol'] !== null) {
                if (isset($symbols[$row['usda_symbol']])) {
                    throw new RuntimeException("$where: USDA symbol {$row['usda_symbol']} is used twice.");
                }
                $symbols[$row['usda_symbol']] = true;
            }
            if (PlantType::tryFrom($row['plant_type']) === null) {
                throw new RuntimeException("$where: plant_type '{$row['plant_type']}' isn't one of: ".implode(', ', array_column(PlantType::cases(), 'value')).'.');
            }
        }

        foreach ($aliases as $row) {
            $where = "species_aliases.csv line {$row['_line']}";
            if ($row['scientific_name'] === null || $row['name'] === null) {
                throw new RuntimeException("$where: scientific_name and name are both required.");
            }
            if (! isset($names[$row['scientific_name']])) {
                throw new RuntimeException("$where: '{$row['scientific_name']}' isn't in species.csv.");
            }
            if (AliasKind::tryFrom((string) $row['kind']) === null) {
                throw new RuntimeException("$where: kind '{$row['kind']}' isn't one of: ".implode(', ', array_column(AliasKind::cases(), 'value')).'.');
            }
        }
    }
}
