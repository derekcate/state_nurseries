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
 * Ohio DNR Buckeye State Tree Nursery. The catalog page shows 24 species
 * and loads the rest through /api/, which robots.txt disallows, so species
 * pages come from the sitemap instead. Each page has JSON-LD (name, price,
 * availability) and a title like "Black Walnut (Juglans nigra) · ...".
 * All seedlings are containerized. Bulk discounts apply to the whole cart,
 * not per species, so only the base price per seedling is recorded.
 */
class Ohio extends Source
{
    private const BASE = 'https://nursery.ohiodnr.gov';

    public function type(): SourceType
    {
        return SourceType::Html;
    }

    public function rows(): array
    {
        $sitemap = $this->http->get(self::BASE.'/sitemap.xml')->body();
        preg_match_all('#<loc>\s*(https://nursery\.ohiodnr\.gov/catalog/[a-z0-9-]+)\s*</loc>#', $sitemap, $m);
        $urls = array_values(array_unique($m[1]));
        if (! $urls) {
            throw new FetchException('The sitemap lists no catalog pages. The site may have changed.');
        }

        $rows = [];
        foreach ($urls as $url) {
            $page = $this->http->html($url);
            $product = null;
            foreach ($page->querySelectorAll('script[type="application/ld+json"]') as $script) {
                $data = json_decode($script->textContent, true);
                if (($data['@type'] ?? null) === 'Product') {
                    $product = $data;
                }
            }
            if (! $product) {
                continue;
            }
            preg_match('/\(([A-Z][a-z]+ (?:x |× )?[a-z][a-z\-]+(?: (?:var|ssp|subsp)\. [a-z]+)?)\)/u', Text::plain($page->querySelector('title')?->textContent), $latin);
            $price = $product['offers']['price'] ?? null;

            $rows[] = new CatalogRow(
                rawName: Text::plain($product['name']),
                stockType: StockType::Container,
                scientificName: $latin[1] ?? null,
                price: $price !== null && $price !== '' ? Text::money($price) : null,
                priceUnit: PriceUnit::Each,
                inStock: str_ends_with($product['offers']['availability'] ?? '', '/InStock'),
                sourceUrl: $url,
            );
        }

        return $rows;
    }
}
