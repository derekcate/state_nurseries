<?php

namespace App\Catalog\Nurseries;

use App\Catalog\CatalogRow;
use App\Catalog\Platforms\Shopify;
use App\Catalog\Text;
use App\Enums\StockType;

/**
 * West Texas Nursery (Shopify). Everything is grown in containers. The store
 * doesn't say how many seedlings a price buys, so bundle size and price unit
 * are left empty.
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

        return [new CatalogRow(
            rawName: $title,
            stockType: StockType::Container,
            scientificName: Text::latinName(Text::plain($product['body_html'])),
            sizeOrAge: str_contains($title, 'D40') ? 'D40' : null,
            price: Text::money($product['variants'][0]['price']),
            inStock: collect($product['variants'])->contains('available', true),
            sourceUrl: $this->productUrl($product),
        )];
    }
}
