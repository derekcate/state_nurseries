<?php

namespace App\Catalog\Nurseries;

use App\Catalog\CatalogRow;
use App\Catalog\FetchException;
use App\Catalog\Source;
use App\Catalog\Text;
use App\Enums\PriceUnit;
use App\Enums\SourceType;
use App\Enums\StockType;
use Dom\Element;

/**
 * Minnesota DNR State Forest Nursery. The products list (a few pages) has,
 * per product: name, SKU with the age class ("BW 2-0"), stock status, the
 * order step (100 seedlings) and a price table ("100-999: $1.25",
 * "1,000+: $0.65" per seedling): one row per price tier. Packets and mixed
 * bundles are left out.
 */
class Minnesota extends Source
{
    private const LIST = 'https://webapps.dnr.state.mn.us/nursery/public/products';

    private const MAX_PAGES = 10;

    /** Names that would otherwise be ambiguous. */
    private const LATIN = [
        'Red Cedar - Seedlings' => 'Juniperus virginiana',
        'Norway Pine - Seedlings' => 'Pinus resinosa',
        'Red Oak - Seedlings' => 'Quercus rubra',      // northern red oak; Minnesota has no other
    ];

    public function type(): SourceType
    {
        return SourceType::Html;
    }

    public function rows(): array
    {
        $rows = [];
        $seen = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $doc = $this->http->html(self::LIST, $page > 1 ? ['page' => $page] : []);
            $new = 0;
            foreach ($doc->querySelectorAll('div.card') as $card) {
                $link = $card->querySelector('.card-title a');
                if (! $link || isset($seen[$link->getAttribute('href')])) {
                    continue;
                }
                $seen[$link->getAttribute('href')] = true;
                $new++;
                array_push($rows, ...$this->cardRows($card, Text::plain($link->textContent), 'https://webapps.dnr.state.mn.us'.$link->getAttribute('href')));
            }
            $hasNext = (bool) $doc->querySelector('a[href*="page='.($page + 1).'"]');
            if (! $new || ! $hasNext) {
                break;
            }
        }
        if (! $seen) {
            throw new FetchException('Found no products on the list page. The site layout may have changed.');
        }

        return $rows;
    }

    /** @return list<CatalogRow> */
    private function cardRows(Element $card, string $name, string $url): array
    {
        if (preg_match('/packet|bundles?\b|\bmixed\b/i', $name)) {
            return [];
        }
        $text = Text::plain($card->innerHTML);
        preg_match('/SKU:\s*\S*?\s?(\d-\d)\b/', $text, $age);
        $step = (int) $card->querySelector('input[step]')?->getAttribute('step');
        $inStock = (bool) preg_match('/\bIn Stock\b/i', Text::plain($card->querySelector('.availability')?->textContent));

        $tiers = [];
        foreach ($card->querySelectorAll('.modal-body tbody tr') as $tr) {
            $cells = array_map(fn ($td) => Text::plain($td->textContent), iterator_to_array($tr->querySelectorAll('td')));
            if (count($cells) >= 2 && preg_match('/\$([\d.]+)/', $cells[1], $price)) {
                $tiers[] = [$this->tierLabel($cells[0]), $price[1]];
            }
        }
        if (! $tiers && preg_match('/\(\$([\d.]+) \/ per Seedling\)/', $text, $price)) {
            $tiers[] = [null, $price[1]];
        }
        if (! $tiers) {
            $tiers[] = [null, null];
        }

        $rows = [];
        foreach ($tiers as [$tier, $price]) {
            $rows[] = new CatalogRow(
                rawName: $name,
                stockType: preg_match('/container/i', $name) ? StockType::Container : StockType::Bareroot,
                scientificName: self::LATIN[$name] ?? null,
                sizeOrAge: implode(', ', array_filter([$age[1] ?? null, $tier])) ?: null,
                bundleSize: $step > 1 ? $step : null,
                price: $price !== null ? Text::money($price) : null,
                priceUnit: PriceUnit::Each,
                inStock: $inStock,
                sourceUrl: $url,
            );
        }

        return $rows;
    }

    /** "100-999" => "100 to 999", "1,000+" => "1,000 or more" */
    private function tierLabel(string $range): string
    {
        return str_replace(['-', '+'], [' to ', ' or more'], preg_replace('/\s+/', '', $range));
    }
}
