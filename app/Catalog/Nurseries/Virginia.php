<?php

namespace App\Catalog\Nurseries;

use App\Catalog\CatalogRow;
use App\Catalog\Platforms\WooCommerce;
use App\Enums\PriceUnit;
use App\Enums\StockType;

/**
 * Virginia Department of Forestry (WooCommerce). Bareroot seedlings priced
 * each. Names look like "Oak, White 1-0 (Quercus alba)": the age class and
 * the Latin name come from the name.
 */
class Virginia extends WooCommerce
{
    protected string $baseUrl = 'https://buyvatrees.com';

    protected function rowsFor(array $product): array
    {
        $name = $this->name($product);
        if (preg_match('/bundle|\bpacks?\b|non-plant/i', $name) || in_array('Specialty Packs', $this->categories($product), true)) {
            return [];
        }

        // "(Pinus taeda)" at the end, or "(... 1-0 Pinus taeda)"; drop 'Cultivar' quotes.
        $latin = null;
        if (preg_match('/\(([^()]*)\)\s*$/', $name, $m) || preg_match('/1-0 ([A-Z][a-z]+ [a-z]+)\)\s*$/', $name, $m)) {
            $latin = trim(preg_replace("/[‘’'].*?[‘’']/u", '', $m[1]));
        }
        preg_match('/\b(\d-\d)\b/', $name, $age);

        return [new CatalogRow(
            rawName: $name,
            stockType: StockType::Bareroot,
            scientificName: $latin,
            sizeOrAge: $age[1] ?? null,
            price: $this->price($product),
            priceUnit: PriceUnit::Each,
            inStock: (bool) $product['is_in_stock'],
            sourceUrl: $product['permalink'],
        )];
    }
}
