<?php

namespace App\Catalog\Nurseries;

use App\Catalog\CatalogRow;
use App\Catalog\Platforms\Shopify;
use App\Catalog\Text;
use App\Enums\PriceUnit;
use App\Enums\StockType;

/**
 * West Texas Nursery (Shopify). Everything is grown in containers. The
 * product feed doesn't say how many seedlings a price buys; each product page
 * does, under the price: "(for 25 seedlings)". So this reads every product
 * page too (about 25 requests). Without that line, quantity is left empty.
 */
class WestTexas extends Shopify
{
    protected string $baseUrl = 'https://westtexasnursery.com';

    protected function rowsFor(array $product): array
    {
        $title = Text::plain($product['title']);
        if (preg_match('/bundle|\bpacks?\b|non-plant|store is now|gift card/i', $title)) {
            return [];
        }
        $seedlings = $this->seedlingsPerPrice($product);

        return [new CatalogRow(
            rawName: $title,
            stockType: StockType::Container,
            scientificName: Text::latinName(Text::plain($product['body_html'])),
            sizeOrAge: str_contains($title, 'D40') ? 'D40' : null,
            price: Text::money($product['variants'][0]['price']),
            bundleSize: $seedlings,
            priceUnit: $seedlings ? PriceUnit::Bundle : null,
            inStock: collect($product['variants'])->contains('available', true),
            sourceUrl: $this->productUrl($product),
        )];
    }

    /** The "(for 25 seedlings)" line on the product page. */
    private function seedlingsPerPrice(array $product): ?int
    {
        $page = $this->http->get($this->productUrl($product))->body();

        return preg_match('/\(for ([\d,]+) seedlings?\)/i', $page, $m) ? (int) str_replace(',', '', $m[1]) : null;
    }
}
