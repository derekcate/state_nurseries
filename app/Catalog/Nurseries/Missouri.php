<?php

namespace App\Catalog\Nurseries;

use App\Catalog\CatalogRow;
use App\Catalog\FetchException;
use App\Catalog\Source;
use App\Catalog\Text;
use App\Enums\PriceUnit;
use App\Enums\SourceType;
use App\Enums\StockType;

/**
 * George O. White State Forest Nursery, Missouri Department of Conservation.
 *
 * Written by Derek: this site's robots.txt doesn't allow Anthropic's
 * crawlers, so Claude didn't look at its pages. See docs/writing-a-reader.md.
 *
 * TODO: describe the store in a sentence or two once you know it: which page
 * lists the plants, and what each product shows (name, Latin name, price,
 * bundle size, sold out).
 */
class Missouri extends Source
{
    private const PLANT_LIST = ['https://mdc12.mdc.mo.gov/Applications/TreeSeedling/',
        'https://mdc12.mdc.mo.gov/Applications/TreeSeedling/?page=2',
        'https://mdc12.mdc.mo.gov/Applications/TreeSeedling/?page=3',
        'https://mdc12.mdc.mo.gov/Applications/TreeSeedling/?page=4',
        'https://mdc12.mdc.mo.gov/Applications/TreeSeedling/?page=5',
    ];

    private const BASE = 'https://mdc12.mdc.mo.gov';

    private const PRODUCT = 'div.thumbnail';

    private const NAME = 'div.caption h4';

    private const LATIN_NAME = 'div.caption h5 i';

    private const PRICE = '';

    /** Missouri's order rule (from the order page): at least 10, then multiples of 25. */
    private const MINIMUM = 10;

    private const STEP = 25;

    /** "25-75" => "25 to 75", "100+" => "100 or more", "10" => "10". */
    private function tierLabel(string $qty): string
    {
        $qty = Text::plain($qty);
        if (preg_match('/^(\d+)\s*-\s*(\d+)$/', $qty, $m)) {
            return "$m[1] to $m[2]";
        }
        if (preg_match('/^(\d+)\s*\+$/', $qty, $m)) {
            return "$m[1] or more";
        }

        return $qty;
    }

    public function type(): SourceType
    {
        return SourceType::Html;
    }

    public function rows(): array
    {
        $rows = [];
        foreach (self::PLANT_LIST as $url) {
            $page = $this->http->html($url);

            foreach ($page->querySelectorAll(self::PRODUCT) as $product) {
                // Text::plain() turns HTML into plain text with single spaces.
                $name = Text::plain($product->querySelector(self::NAME)?->textContent);
                if (str_starts_with($name, 'Mixed')) {
                    continue;   // a mix of several species isn't one plant
                }
                $latinName = Text::plain($product->querySelector(self::LATIN_NAME)?->textContent);

                $form = $product->querySelector('div.caption form');
                $orderUrl = $form?->getAttribute('action');

                $orderUrl = $orderUrl !== null ? self::BASE.$orderUrl : null;

                $order = $this->http->html($orderUrl);

                foreach ($order->querySelectorAll('table.pricingTable tr') as $tr) {
                    $cells = $tr->querySelectorAll('td');

                    if (count($cells) < 2) {
                        continue;   // the header row has <th> cells, not <td>
                    }

                    $label = $this->tierLabel($cells->item(0)->textContent);
                    preg_match('/\$([\d,]+(?:\.\d+)?)/', $cells->item(1)->textContent, $price);

                    $rows[] = new CatalogRow(
                        rawName: $name,
                        stockType: StockType::Bareroot,
                        scientificName: $latinName ?: null,
                        sizeOrAge: $label,
                        bundleSize: $label === (string) self::MINIMUM ? self::MINIMUM : self::STEP,
                        price: isset($price[1]) ? Text::money(str_replace(',', '', $price[1])) : null,
                        priceUnit: PriceUnit::Each,
                        inStock: ! str_contains(strtoupper(Text::plain($product->querySelector('figcaption')?->textContent)), 'SOLD OUT'),
                        sourceUrl: $orderUrl,
                    );
                }
            }
            if (! $rows) {
                throw new FetchException('Found no products on the plant list page. Check the PRODUCT selector, or the store layout may have changed.');
            }
        }

        return $rows;
    }
}
