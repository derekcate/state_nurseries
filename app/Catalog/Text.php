<?php

namespace App\Catalog;

/** Small helpers for turning store text into clean values. */
class Text
{
    /** HTML to one line of plain text. */
    public static function plain(?string $html): string
    {
        $html = preg_replace('#<(style|script)\b.*?</\1>#is', ' ', $html ?? '');
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{a0}", ' ', $text)));
    }

    /** "12.5" or "1250" cents => "12.50"; keeps a third decimal if there is one ("0.078"). */
    public static function money(string|int|float $amount, int $minorUnits = 0): string
    {
        $value = round((float) $amount / (10 ** $minorUnits), 3);
        $cents = round($value * 100, 6);

        return number_format($value, $cents == floor($cents) ? 2 : 3, '.', '');
    }

    /**
     * Finds a Latin name in a product description, e.g. "Latin Name Quercus
     * macrocarpa" or "Bur oak, Quercus macrocarpa, or ...". Returns null when
     * there's no clear one: the species matcher then uses the product name.
     */
    public static function latinName(string $text): ?string
    {
        $binomial = '([A-Z][a-z]+ (?:x )?[a-z][a-z\-]{2,}(?: var\. [a-z]+)?)';
        foreach ([
            "/Latin Name:?\s+$binomial/",
            "/^[^.]{0,80}?\b$binomial\s*(?:'[^']*['\"])?\s*,\s*or\b/",
            "/^\d+ \w+ per unit (?:[A-Z][A-Za-z ]+? )?$binomial\b/",
        ] as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                return $m[1];
            }
        }

        return null;
    }
}
