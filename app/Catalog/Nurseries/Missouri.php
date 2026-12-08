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
    /** TODO: the page that lists the plants (the address in your browser's address bar). */
    private const PLANT_LIST = '';

    /** TODO: CSS selector that matches each product on that page, like 'li.product-list'. */
    private const PRODUCT = '';

    /** TODO: inside one product, the selector for its name, like 'a.product-link'. */
    private const NAME = '';

    /** TODO: inside one product, the selector for its price, like '.price'. */
    private const PRICE = '';

    public function type(): SourceType
    {
        return SourceType::Html;
    }

    public function rows(): array
    {
        if (self::PLANT_LIST === '') {
            throw new FetchException('This reader isn\'t finished yet: fill in the TODOs in '.self::class.'.');
        }

        $page = $this->http->html(self::PLANT_LIST);
        $rows = [];
        foreach ($page->querySelectorAll(self::PRODUCT) as $product) {
            // Text::plain() turns HTML into plain text with single spaces.
            $name = Text::plain($product->querySelector(self::NAME)?->textContent);
            $text = Text::plain($product->innerHTML);  // everything the product shows
            if ($name === '') {
                continue;
            }

            // "$1.25" or "$41.00" => 1.25 or 41.00
            preg_match('/\$([\d,]+(?:\.\d+)?)/', Text::plain($product->querySelector(self::PRICE)?->textContent), $price);

            // TODO: if the price is for a bundle, find the count, e.g. "bundle of 25":
            // preg_match('/bundle of (\d+)/i', $text, $bundle);

            $rows[] = new CatalogRow(
                rawName: $name,
                stockType: StockType::Bareroot,      // TODO: Bareroot, Container, Plug, Seed or Cutting
                scientificName: null,                  // TODO: e.g. Text::plain($product->querySelector('i')?->textContent) ?: null
                sizeOrAge: null,                      // TODO: e.g. '1-0', '12-18 in', or null
                bundleSize: null,                     // TODO: e.g. isset($bundle[1]) ? (int) $bundle[1] : null
                price: isset($price[1]) ? Text::money(str_replace(',', '', $price[1])) : null,
                priceUnit: PriceUnit::Each,           // TODO: Each (per seedling) or Bundle (per bundle)
                inStock: ! str_contains(strtolower($text), 'sold out'), // TODO: the site's own wording
                sourceUrl: self::PLANT_LIST,          // TODO: the product's own page, if it has one
            );
        }
        if (! $rows) {
            throw new FetchException('Found no products on the plant list page. Check the PRODUCT selector, or the store layout may have changed.');
        }

        return $rows;
    }
}
