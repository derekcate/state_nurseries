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
 * Iowa DNR State Forest Nursery (a Shift4Shop store). Each category page
 * lists its products; prices are on the product pages, one per size option
 * (e.g. "3-0"), per seedling, sold in groups of 25. Packets (mixed bundles)
 * are left out. One request per product, so a full read takes a few minutes.
 */
class Iowa extends Source
{
    private const BASE = 'https://nursery.iowadnr.gov/';

    private const CATEGORIES = [
        'Conifers_c_11.html',
        'Native-Iowa-Hardwoods_c_1.html',
        'Small-Trees-and-Shrubs_c_7.html',
    ];

    public function type(): SourceType
    {
        return SourceType::Html;
    }

    public function rows(): array
    {
        $products = [];
        foreach (self::CATEGORIES as $category) {
            $page = $this->http->html(self::BASE.$category);
            // The category's own list, not the "recently viewed" carousel below it.
            foreach ($page->querySelectorAll('div.product-items > div.product-item .name a') as $link) {
                $name = Text::plain($link->textContent);
                if (! preg_match('/\bmixed\b|\bpackets?\b/i', $name)) {
                    $products[$link->getAttribute('href')] = $name;
                }
            }
        }
        if (! $products) {
            throw new FetchException('Found no products on the category pages. The store layout may have changed.');
        }

        $rows = [];
        foreach ($products as $href => $name) {
            array_push($rows, ...$this->productRows(self::BASE.ltrim($href, '/'), $name));
        }

        return $rows;
    }

    /** @return list<CatalogRow> */
    private function productRows(string $url, string $name): array
    {
        $page = $this->http->html($url);
        $text = Text::plain($page->querySelector('[itemprop="description"]')?->innerHTML);
        $inventory = (int) preg_replace('/\D/', '', $page->getElementById('product_inventory')?->textContent ?? '');

        preg_match('/\(\s*([A-Z][a-z]+ (?:x )?[a-z][a-z\-]{2,}(?: (?:var|ssp|subsp)\. [a-z]+)?)\s*\)/', $text, $latin);
        $pageText = Text::plain($page->body?->innerHTML);
        preg_match('/Sold in (?:groups|bundles|lots|multiples) of (\d+)/i', $pageText, $group);
        $stock = match (true) {
            (bool) preg_match('/cutting/i', $name) => StockType::Cutting,
            (bool) preg_match('/\bcontainer/i', $name.' '.$text) && ! preg_match('/bare ?root/i', $text) => StockType::Container,
            default => StockType::Bareroot,
        };

        // Size options are radio buttons; each has a hidden price_<id> field.
        $options = [];
        foreach ($page->querySelectorAll('input.customoption[type="radio"]') as $radio) {
            $id = $radio->getAttribute('value');
            $label = $page->getElementById($id);
            $price = $page->querySelector("input[name=\"price_$id\"]")?->getAttribute('value');
            $options[] = [Text::plain($label?->textContent ?? ''), $price];
        }
        if (! $options) {
            $options[] = [null, $page->querySelector('[itemprop="price"]')?->getAttribute('content')];
        }

        $rows = [];
        foreach ($options as [$size, $price]) {
            $rows[] = new CatalogRow(
                rawName: $name,
                stockType: $stock,
                scientificName: $latin[1] ?? null,
                sizeOrAge: $size ?: null,
                bundleSize: isset($group[1]) ? (int) $group[1] : null,
                price: $price !== null && (float) $price > 0 ? Text::money($price) : null,
                priceUnit: PriceUnit::Each,
                inStock: $inventory > 0,
                sourceUrl: $url,
            );
        }

        return $rows;
    }
}
