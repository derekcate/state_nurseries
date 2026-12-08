<?php

namespace App\Catalog\Nurseries;

use App\Catalog\CatalogRow;
use App\Catalog\Platforms\Shopify;
use App\Catalog\Text;
use App\Enums\PriceUnit;
use App\Enums\StockType;

/**
 * Kansas Forest Service Tree Store (Shopify). Each product is one bundle,
 * usually 25 plants; the description says how many ("25 plants per unit")
 * and usually gives the Latin name.
 */
class Kansas extends Shopify
{
    protected string $baseUrl = 'https://kansas-forest-service-3749.myshopify.com';

    /** Products whose description has no Latin name (or one the finder misreads). */
    private const LATIN = [
        'Virginia Pine' => 'Pinus virginiana',
        'Blackjack Oak' => 'Quercus marilandica',
        'Bur Oak Seed' => 'Quercus macrocarpa',     // "100 acorns per unit Bur oak seed ..."
        'Pecan Seed' => 'Carya illinoinensis',
    ];

    protected function rowsFor(array $product): array
    {
        $title = Text::plain($product['title']);
        if ($product['product_type'] === 'Non-Plant Items' || preg_match('/bundle|\bpacks?\b|non-plant|store is now/i', $title)) {
            return [];
        }

        $text = Text::plain($product['body_html']);
        $variant = $product['variants'][0];
        preg_match('/(\d+)\s+(?:plants|acorns|pecans|cuttings|seeds?)\s+per unit/', $text, $per);

        $stock = match (true) {
            $product['product_type'] === 'Seed' => StockType::Seed,
            str_contains($text, 'cuttings per unit') => StockType::Cutting,
            str_contains($text, 'containerized seedlings') && str_contains($text, 'are sold') => StockType::Container,
            default => StockType::Bareroot,
        };

        return [new CatalogRow(
            rawName: $title,
            stockType: $stock,
            scientificName: self::LATIN[$title] ?? Text::latinName($text),
            bundleSize: isset($per[1]) ? (int) $per[1] : null,
            price: Text::money($variant['price']),
            priceUnit: PriceUnit::Bundle,
            inStock: (bool) $variant['available'],
            sourceUrl: $this->productUrl($product),
        )];
    }
}
