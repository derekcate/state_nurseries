<?php

namespace App\Console\Commands;

use App\Enums\OperatorType;
use App\Enums\SalesMode;
use App\Enums\StateStatus;
use App\Models\Nursery;
use App\Models\State;
use App\Support\CsvFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Loads data/states.csv and data/nurseries.csv into the database.
 *
 * The CSV files in git are the source of truth. Running this again updates
 * every row to match them, and removes nurseries that are no longer listed.
 * Nothing is written unless both files are valid.
 */
class ImportDirectory extends Command
{
    protected $signature = 'import:directory {--dir= : Folder holding states.csv and nurseries.csv (default: data/)}';

    protected $description = 'Load the states and nurseries CSV files into the database';

    public function handle(): int
    {
        $dir = rtrim($this->option('dir') ?: base_path('data'), '/');

        try {
            $states = CsvFile::read("$dir/states.csv");
            $nurseries = CsvFile::read("$dir/nurseries.csv");
            $this->validateStates($states);
            $this->validateNurseries($nurseries, array_column($states, 'code'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
            $this->error('Nothing was imported.');

            return self::FAILURE;
        }

        $removed = DB::transaction(function () use ($states, $nurseries) {
            foreach ($states as $row) {
                State::updateOrCreate(['code' => $row['code']], [
                    'name' => $row['name'],
                    'slug' => Str::slug($row['name']),
                    'status' => $row['status'],
                    'status_note' => $row['status_note'],
                    'status_url' => $row['status_url'],
                    'district_sales_url' => $row['district_sales_url'] ?? null,
                    'district_sales_note' => $row['district_sales_note'] ?? null,
                ]);
            }

            foreach ($nurseries as $row) {
                $nursery = Nursery::updateOrCreate(['slug' => $row['slug']], [
                    'state_code' => $row['state'],
                    'name' => $row['name'],
                    'operator' => $row['operator'],
                    'operator_type' => $row['operator_type'],
                    'sales_mode' => $row['sales_mode'],
                    'store_url' => $row['store_url'],
                    'info_url' => $row['info_url'],
                    'phone' => $row['phone'],
                    'email' => $row['email'],
                    'eligibility' => $row['eligibility'],
                    'sells_out_of_state' => $this->bool($row['sells_out_of_state']),
                    'sells_to' => $this->codes($row['sells_to'] ?? null) ? implode(' ', $this->codes($row['sells_to'])) : null,
                    'ships' => $this->bool($row['ships']),
                    'conservation_only' => $this->bool($row['conservation_only']),
                    'min_order' => $row['min_order'],
                    'ordering_season' => $row['ordering_season'],
                    'notes' => $row['notes'],
                    'last_verified' => $row['last_verified'],
                ]);
                $nursery->alsoServes()->sync($this->codes($row['also_serves']));
            }

            $stale = Nursery::whereNotIn('slug', array_column($nurseries, 'slug'))->get();
            $stale->each->delete();

            return $stale->pluck('slug')->all();
        });

        $this->info(sprintf('Imported %d states and %d nurseries.', count($states), count($nurseries)));
        foreach ($removed as $slug) {
            $this->warn("Removed nursery no longer in the CSV: $slug");
        }

        return self::SUCCESS;
    }

    private function validateStates(array $rows): void
    {
        $seen = [];
        foreach ($rows as $row) {
            $where = "states.csv line {$row['_line']}";
            $this->require($row, ['code', 'name', 'status'], $where);
            if (! preg_match('/^[A-Z]{2}$/', $row['code'])) {
                throw new RuntimeException("$where: code '{$row['code']}' must be two capital letters.");
            }
            if (isset($seen[$row['code']])) {
                throw new RuntimeException("$where: state {$row['code']} is listed twice.");
            }
            $seen[$row['code']] = true;
            $this->enum(StateStatus::class, $row['status'], "$where: status");
            $url = $row['district_sales_url'] ?? null;
            if ($url !== null && ! filter_var($url, FILTER_VALIDATE_URL)) {
                throw new RuntimeException("$where: district_sales_url '$url' isn't a valid URL.");
            }
            if (($url === null) !== (($row['district_sales_note'] ?? null) === null)) {
                throw new RuntimeException("$where: district_sales_url and district_sales_note go together: fill in both or neither.");
            }
        }
    }

    private function validateNurseries(array $rows, array $stateCodes): void
    {
        $seen = [];
        foreach ($rows as $row) {
            $where = "nurseries.csv line {$row['_line']}";
            $this->require($row, ['state', 'slug', 'name', 'operator', 'operator_type', 'sales_mode'], $where);
            if (! in_array($row['state'], $stateCodes, true)) {
                throw new RuntimeException("$where: state '{$row['state']}' isn't in states.csv.");
            }
            if (! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $row['slug'])) {
                throw new RuntimeException("$where: slug '{$row['slug']}' may only use lowercase letters, digits and dashes.");
            }
            if (isset($seen[$row['slug']])) {
                throw new RuntimeException("$where: slug '{$row['slug']}' is used twice.");
            }
            $seen[$row['slug']] = true;
            $this->enum(OperatorType::class, $row['operator_type'], "$where: operator_type");
            $this->enum(SalesMode::class, $row['sales_mode'], "$where: sales_mode");
            foreach (['sells_out_of_state', 'ships', 'conservation_only'] as $column) {
                if (! in_array($row[$column], [null, '0', '1'], true)) {
                    throw new RuntimeException("$where: $column must be 1, 0 or empty, not '{$row[$column]}'.");
                }
            }
            foreach (['store_url', 'info_url'] as $column) {
                if ($row[$column] !== null && ! filter_var($row[$column], FILTER_VALIDATE_URL)) {
                    throw new RuntimeException("$where: $column '{$row[$column]}' isn't a valid URL.");
                }
            }
            if ($row['last_verified'] !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $row['last_verified'])) {
                throw new RuntimeException("$where: last_verified must look like 2026-12-05.");
            }
            foreach (['also_serves', 'sells_to'] as $column) {
                foreach ($this->codes($row[$column] ?? null) as $code) {
                    if (! in_array($code, $stateCodes, true)) {
                        throw new RuntimeException("$where: $column '$code' isn't in states.csv.");
                    }
                }
            }
            if (($row['sells_to'] ?? null) !== null && $row['sells_out_of_state'] !== '1') {
                throw new RuntimeException("$where: sells_to lists states, so sells_out_of_state must be 1.");
            }
        }
    }

    private function require(array $row, array $columns, string $where): void
    {
        foreach ($columns as $column) {
            if (($row[$column] ?? null) === null) {
                throw new RuntimeException("$where: $column is empty.");
            }
        }
    }

    /** @param class-string<\BackedEnum> $enum */
    private function enum(string $enum, string $value, string $where): void
    {
        if ($enum::tryFrom($value) === null) {
            $allowed = implode(', ', array_map(fn ($case) => $case->value, $enum::cases()));
            throw new RuntimeException("$where '$value' isn't one of: $allowed.");
        }
    }

    private function bool(?string $value): ?bool
    {
        return $value === null ? null : $value === '1';
    }

    /** "DE" or "DE PA" or "DE;PA" -> ['DE', 'PA'] */
    private function codes(?string $value): array
    {
        return $value === null ? [] : preg_split('/[\s;,]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
    }
}
