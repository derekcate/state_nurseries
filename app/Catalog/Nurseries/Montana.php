<?php

namespace App\Catalog\Nurseries;

use App\Catalog\CatalogRow;
use App\Catalog\Platforms\Shopify;
use App\Catalog\Text;
use App\Enums\PriceUnit;
use App\Enums\StockType;

/**
 * Montana DNRC Conservation Seedling Nursery (Shopify). Each product has one
 * option per container size and seed source, e.g. "10ci, QTY 24, Missoula
 * County": 10-cubic-inch containers sold in units of 24 seedlings. Seeds are
 * sold by weight ("1/4 Ounce"). Seed mixes are left out: they aren't one species.
 */
class Montana extends Shopify
{
    protected string $baseUrl = 'https://conservationseedlings.mtdnrc.gov';

    protected function rowsFor(array $product): array
    {
        $title = Text::plain($product['title']);
        if (preg_match('/\bmix\b|gift card/i', $title)) {
            return [];
        }
        $seed = $product['product_type'] === 'Seed';
        $latin = $this->latinName(Text::plain($product['body_html']));

        $rows = [];
        foreach ($product['variants'] as $variant) {
            $option = Text::plain($variant['title']);
            $bundle = null;
            $size = $option;
            // "10ci, QTY 24, Utah", "10 cu. in., QTY 24, Ravalli County", "175ci, QTY 9 Black Hills"
            if (preg_match('/^(\d+)\s*(?:ci|cu\.?\s*in)\.?,?\s*QTY\s*(\d+),?\s*(.*)$/i', $option, $m)) {
                $bundle = (int) $m[2];
                $size = "$m[1] cu in".($m[3] !== '' ? ", source: $m[3]" : '');
            } elseif ($seed) {
                $size = strtolower($option);
            }

            $rows[] = new CatalogRow(
                rawName: $seed ? trim(preg_replace('/\(seed\)/i', '', $title)).' seed' : $title,
                stockType: $seed ? StockType::Seed : StockType::Container,
                scientificName: $latin,
                sizeOrAge: $size,
                bundleSize: $bundle,
                price: Text::money($variant['price']),
                priceUnit: $bundle ? PriceUnit::Bundle : null,
                inStock: (bool) $variant['available'],
                sourceUrl: $this->productUrl($product),
            );
        }

        return $rows;
    }

    /** The Latin name follows the "ORDERING QUANTITIES ... -----" notice, or starts the text. */
    private function latinName(string $text): ?string
    {
        $text = preg_replace('/^.*?-{5,}\s*/', '', $text);
        if (preg_match('/^([A-Z][a-z]+ (?:x )?[A-Za-z][a-z\-]{2,}(?: (?:var|ssp|subsp)\. [a-z]+)?)\b/', $text, $m)) {
            return ucfirst(strtolower($m[1]));
        }

        return null;
    }
}
