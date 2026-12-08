<?php

namespace App\Catalog\Nurseries;

use App\Catalog\CatalogRow;
use App\Catalog\Platforms\WooCommerce;
use App\Catalog\Text;
use App\Enums\PriceUnit;
use App\Enums\StockType;

/**
 * East Tennessee Nursery (WooCommerce). Bareroot seedlings priced each but
 * sold in lots of 25. The short description starts "Nuttall oak, Quercus
 * texana SPECIES SOLD ONLY IN LOTS OF 25".
 */
class Tennessee extends WooCommerce
{
    protected string $baseUrl = 'https://store.planttntrees.tn.gov';

    protected function rowsFor(array $product): array
    {
        $name = $this->name($product);
        if (preg_match('/\bpacks?\b|gift card|bundle(?! size)/i', $name)) {
            return [];
        }
        $short = Text::plain($product['short_description'] ?? '');
        preg_match('/^[^,]*,\s*([A-Z][a-z]+ (?:x )?[a-z][a-z\-]{2,})/', $short, $latin);
        preg_match('/LOTS OF (\d+)/i', $short, $lot);

        return [new CatalogRow(
            rawName: $name,
            stockType: StockType::Bareroot,
            scientificName: $latin[1] ?? null,
            bundleSize: isset($lot[1]) ? (int) $lot[1] : null,
            price: $this->price($product),
            priceUnit: PriceUnit::Each,
            inStock: (bool) $product['is_in_stock'],
            sourceUrl: $product['permalink'],
        )];
    }
}
