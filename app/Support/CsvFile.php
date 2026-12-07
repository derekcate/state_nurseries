<?php

namespace App\Support;

use RuntimeException;

class CsvFile
{
    /**
     * Reads a CSV with a header row. Cells are trimmed and empty cells become
     * null. Each row gets a '_line' key for error messages.
     *
     * @param  list<string>  $requiredColumns
     * @return list<array<string, string|int|null>>
     */
    public static function read(string $path, array $requiredColumns = []): array
    {
        if (! is_readable($path)) {
            throw new RuntimeException("Can't read $path.");
        }

        $name = basename($path);
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle, escape: '') ?: [];
        if ($missing = array_diff($requiredColumns, $header)) {
            fclose($handle);
            throw new RuntimeException("$name is missing the column(s): ".implode(', ', $missing).'.');
        }

        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($handle, escape: '')) !== false) {
            $line++;
            if ($cells === [null]) {
                continue; // blank line
            }
            if (count($cells) !== count($header)) {
                fclose($handle);
                throw new RuntimeException(sprintf('%s line %d has %d columns; the header has %d.', $name, $line, count($cells), count($header)));
            }
            $row = array_combine($header, array_map(fn ($v) => trim($v) === '' ? null : trim($v), $cells));
            $row['_line'] = $line;
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }
}
