<?php

namespace App\Catalog\Nurseries;

use App\Catalog\CatalogRow;
use App\Catalog\FetchException;
use App\Catalog\Source;
use App\Catalog\Text;
use App\Enums\PriceUnit;
use App\Enums\SourceType;
use App\Enums\StockType;
use App\Models\Species;
use Dom\HTMLDocument;

/**
 * Georgia Forestry Commission, Flint River Nursery (k-eCommerce store at
 * gaseedlings.org). Category pages carry each product as JSON-LD
 * (name, URL, stock status); "Hardwood" splits into sub-category pages that
 * are followed. Each product page lists quantity price tiers, e.g. "10x USD
 * $4.000 /Each 50x USD $1.200 /Each": one row per tier, labelled "50 or
 * more". Some descriptions start with the Latin name.
 */
class Georgia extends Source
{
    private const BASE = 'https://gaseedlings.org';

    private const START = ['/pine', '/hardwood', '/containerized'];

    /** Site pages that aren't categories. */
    private const SKIP = ['/contact-us', '/my-account', '/my-shopping-cart', '/user-login'];

    private const MAX_CATEGORY_PAGES = 30;

    public function type(): SourceType
    {
        return SourceType::Html;
    }

    public function rows(): array
    {
        $products = [];
        $queue = self::START;
        $seen = array_fill_keys(self::START, true);
        for ($pages = 0; $queue && $pages < self::MAX_CATEGORY_PAGES; $pages++) {
            $response = $this->http->get(self::BASE.array_shift($queue));
            $page = HTMLDocument::createFromString($response->body(), LIBXML_NOERROR);
            foreach ($this->jsonLdProducts($page) as $product) {
                $products[$product['offers']['url']] = $product;
            }
            foreach ($page->querySelectorAll('a[href]') as $a) {
                $path = preg_replace('#^'.preg_quote(self::BASE, '#').'#', '', $a->getAttribute('href'));
                if (preg_match('#^/[a-z0-9-]+$#', $path) && ! in_array($path, self::SKIP, true) && ! isset($seen[$path])) {
                    $seen[$path] = true;
                    $queue[] = $path;
                }
            }
        }
        if (! $products) {
            throw new FetchException('Found no products on the category pages. The store layout may have changed.');
        }

        $rows = [];
        foreach ($products as $url => $product) {
            array_push($rows, ...$this->productRows($url, $product));
        }

        return $rows;
    }

    /** @return list<array> */
    private function jsonLdProducts(HTMLDocument $page): array
    {
        $products = [];
        foreach ($page->querySelectorAll('script[type="application/ld+json"]') as $script) {
            $data = json_decode($script->textContent, true);
            if (($data['@type'] ?? null) === 'Product' && isset($data['offers']['url'])) {
                $products[] = $data;
            }
        }

        return $products;
    }

    /** @return list<CatalogRow> */
    private function productRows(string $url, array $product): array
    {
        $name = Text::plain($product['name']);
        $text = Text::plain($this->http->html($url)->body?->innerHTML);
        $stock = str_contains($product['category'] ?? '', 'Containerized') || preg_match('/containeri[sz]ed/i', $name)
            ? StockType::Container : StockType::Bareroot;
        $inStock = str_ends_with($product['offers']['availability'] ?? '', 'InStock');

        // "Product Code: NUR29 Live Oak Quercus Virginiana , also known as ...":
        // the description repeats the name, then may give the Latin name.
        $latin = match (true) {
            str_contains($name, 'Loblolly') => 'Pinus taeda',     // breeding lines: "Georgia Giants Loblolly"
            str_contains($name, 'Slash') => 'Pinus elliottii',
            default => null,
        };
        // Only a known genus counts, so "Redbud Small ornamental ..." isn't taken as Latin.
        if ($latin === null && preg_match('/Product Code:\s*\S+\s+'.preg_quote($name, '/').'\s+([A-Z][a-z]+) ([A-Za-z][a-z\-]{2,})\b/', $text, $m)
            && Species::where('scientific_name', 'like', $m[1].' %')->exists()) {
            $latin = $m[1].' '.strtolower($m[2]);
        }

        preg_match_all('/([\d,]+)x USD \$([\d.]+) \/Each/', $text, $tiers, PREG_SET_ORDER);
        if (! $tiers) {
            $tiers = [[null, null, $product['offers']['price'] ?? null]];
        }

        $rows = [];
        foreach ($tiers as [, $quantity, $price]) {
            $rows[] = new CatalogRow(
                rawName: $name,
                stockType: $stock,
                scientificName: $latin,
                sizeOrAge: $quantity ? str_replace(',', '', $quantity).' or more' : null,
                price: $price !== null ? Text::money($price) : null,
                priceUnit: PriceUnit::Each,
                inStock: $inStock,
                sourceUrl: $url,
            );
        }

        return $rows;
    }
}
