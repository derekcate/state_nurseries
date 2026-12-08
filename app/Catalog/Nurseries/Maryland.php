<?php

namespace App\Catalog\Nurseries;

use App\Catalog\CatalogRow;
use App\Catalog\FetchException;
use App\Catalog\Source;
use App\Catalog\Text;
use App\Enums\PriceUnit;
use App\Enums\SourceType;
use App\Enums\StockType;
use Dom\HTMLDocument;

/**
 * John S. Ayton State Tree Nursery, Maryland DNR.
 *
 * Written by Derek: this site's robots.txt doesn't allow Anthropic's
 * crawlers, so Claude didn't look at its pages. See docs/writing-a-reader.md.
 *
 * TODO: describe the store in a sentence or two once you know it: which page
 * lists the plants, and what each product shows (name, Latin name, price,
 * bundle size, sold out).
 * The plants are listed on 3 pages:
 * https://nursery.dnr.maryland.gov/category-s/1817.htm - conifers, price listed per seedling, but bundles of 50
 * https://nursery.dnr.maryland.gov/category-s/1819.htm - deciduous trees, price listed per seedling, but bundles of 25
 * https://nursery.dnr.maryland.gov/category-s/1829.htm - deciduous shrubs, price listed per seedling, but bundles of 25
 * Each page has a table with 5 columns: a plant column, a separator column, a plant column, a separator column, a plant column
 * Unfortunately the data for a single plant is split across multiple rows in the table, so we have to parse the table carefully to get all the data for each plant.
 */
class Maryland extends Source
{
    /** TODO: the page that lists the plants (the address in your browser's address bar). */
    private const PLANT_LIST = [
        'https://nursery.dnr.maryland.gov/category-s/1817.htm', // conifers
        'https://nursery.dnr.maryland.gov/category-s/1819.htm', // deciduous trees
        'https://nursery.dnr.maryland.gov/category-s/1829.htm', // deciduous shrubs
    ];

    // /** TODO: CSS selector that matches each product on that page, like 'li.product-list'. */
    // private const PRODUCT = '';

    // /** TODO: inside one product, the selector for its name, like 'a.product-link'. */
    // private const NAME = '';

    // /** TODO: inside one product, the selector for its price, like '.price'. */
    // private const PRICE = '';

    public function type(): SourceType
    {
        return SourceType::Html;
    }

    /** One entry per plant, in page order: [Latin name, size, the whole description's text]. */
    private function descriptions(HTMLDocument $page): array
    {
        $found = [];
        foreach ($page->querySelectorAll('em') as $em) {
            // Only the <em> right before "| ... seedlings" is a Latin name.
            $after = trim(preg_replace('/\s+/', ' ', $em->nextSibling?->textContent ?? ''));
            if (! preg_match('/^\|\s*(.*seedlings?.*)$/i', $after, $m)) {
                continue;
            }
            $cell = $em->closest('td');
            $found[] = [trim($em->textContent), $m[1], trim(preg_replace('/\s+/', ' ', $cell?->textContent ?? ''))];
        }

        return $found;
    }

    public function rows(): array
    {
        if (self::PLANT_LIST === '') {
            throw new FetchException('This reader isn\'t finished yet: fill in the TODOs in '.self::class.'.');
        }

        $allrows = [];
        $seen = [];  // rows already read, by key, so a plant on two pages is kept once

        foreach (self::PLANT_LIST as $url) {
            if (! str_starts_with($url, 'https://')) {
                throw new FetchException('The PLANT_LIST URL must start with "https://": '.$url);
            }
            $page = $this->http->html($url);
            $rows = [];

            $names = $page->querySelectorAll("span[itemprop='name']");
            $prices = $page->querySelectorAll('div.product_productprice');
            // $rules = $page->querySelectorAll('hr#horizontalrule');
            $descriptions = $this->descriptions($page);

            if (count($names) !== count($prices) || count($names) !== count($descriptions)) {
                throw new FetchException(sprintf('%s: found %d names, %d prices and %d descriptions.', $url, count($names), count($prices), count($descriptions)));
            }

            foreach ($names as $i => $name) {
                [$latin, $size, $description] = $descriptions[$i];
                preg_match('/\$([\d,]+(?:\.\d+)?)/', $prices->item($i)->textContent, $price);
                // [$description, $latin] = afterRule($rules[$i]);
                // preg_match('/\$([\d,]+(?:\.\d+)?)/', $prices[$i]->textContent, $price);
                preg_match('/sold in bundles? of (\d+)/i', $description, $bundle);
                // printf("%s | %s | $%s | bundle %s\n", trim($name->textContent), $latin, $price[1] ?? '?', $bundle[1] ?? '?');

                $row = new CatalogRow(
                    rawName: Text::plain($name->textContent),
                    stockType: StockType::Bareroot,
                    scientificName: $latin,
                    sizeOrAge: $size,
                    bundleSize: $bundle[1] ?? null,
                    price: $price[1] ?? null,
                    priceUnit: PriceUnit::Each,
                    inStock: null, // TODO: the site's own wording
                    sourceUrl: $url,
                );

                // Some plants are listed on two pages (Chickasaw plum is both a tree and a
                // shrub). Keep the first copy, unless the two disagree on price.
                if (isset($seen[$row->key()])) {
                    if ($seen[$row->key()]->price !== $row->price) {
                        throw new FetchException("{$row->rawName} is listed twice with different prices.");
                    }

                    continue;
                }
                $seen[$row->key()] = $row;
                $rows[] = $row;
            }

            if (! $rows) {
                throw new FetchException('Found no products on the plant list page. Check the PRODUCT selector, or the store layout may have changed.');
            }
            $allrows = array_merge($allrows, $rows);
        }

        return $allrows;
    }
}
