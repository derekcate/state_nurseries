<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Turns plant names into a form that can be compared.
 *
 * normalize() is used for every alias and every search term, so both sides
 * always match the same way. candidates() is only for catalog names, which
 * carry extra words like "1-0", "(improved)" or "- Container".
 */
class SpeciesName
{
    /** Words in catalog names that describe the stock, not the plant. */
    private const NOISE = ['seed', 'seeds', 'seedling', 'seedlings', 'bareroot', 'bare root',
        'container', 'containers', 'containerized', 'd40', 'plug', 'plugs', 'cutting', 'cuttings',
        'hardwood', 'evergreen'];

    /** "Pine, Loblolly" -> "pine loblolly"; "Hawaiʻi" -> "hawaii"; "×" -> "x". */
    public static function normalize(string $name): string
    {
        $name = str_replace(['×', '&'], [' x ', ' and '], $name);
        $name = str_replace(["'", '’', '‘', 'ʻ'], '', $name);
        $name = Str::lower(Str::ascii($name));
        $name = preg_replace('/[^a-z0-9]+/', ' ', $name);

        return trim($name);
    }

    /**
     * Normalized forms to try for a catalog name, most specific first.
     * "Pine, Loblolly Premium (OP) 1-0" gives, among others, "loblolly premium pine".
     * "Texas Red Oak - D40" gives "texas red oak".
     *
     * @return list<string>
     */
    public static function candidates(string $raw): array
    {
        $variants = [$raw];
        $variants[] = $withoutParens = trim(preg_replace('/\([^)]*\)/', ' ', $raw));
        $variants[] = trim(preg_split('/\s+-\s+/', $withoutParens)[0]);

        foreach ($variants as $variant) {
            if (str_contains($variant, ',')) {
                // "Oak, Northern Red" -> "Northern Red Oak"
                $variants[] = implode(' ', array_reverse(array_map('trim', explode(',', $variant))));
            }
        }

        $out = [];
        foreach ($variants as $variant) {
            $normalized = self::normalize($variant);
            $out[] = $normalized;
            $out[] = self::withoutNoise($normalized);
        }

        // Last resort: drop trailing words, down to two ("fraser fir premium
        // family plug 2 year" -> ... -> "fraser fir"; "yellow poplar piedmont"
        // -> "yellow poplar"). Tried after every full-name variant above.
        foreach (array_unique(array_filter($out)) as $candidate) {
            $words = explode(' ', $candidate);
            for ($n = count($words) - 1; $n >= 2; $n--) {
                $out[] = implode(' ', array_slice($words, 0, $n));
            }
        }

        return array_values(array_unique(array_filter($out)));
    }

    private static function withoutNoise(string $normalized): string
    {
        $normalized = preg_replace('/\b\d+ \d+\b/', ' ', $normalized); // age class: "1-0" became "1 0"
        foreach (self::NOISE as $word) {
            $normalized = preg_replace('/\b'.$word.'\b/', ' ', $normalized);
        }

        return trim(preg_replace('/\s+/', ' ', $normalized));
    }
}
