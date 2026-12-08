<?php

namespace App\Catalog\Platforms;

use App\Catalog\CatalogRow;
use App\Catalog\Source;
use App\Catalog\Text;
use App\Enums\SourceType;

/**
 * WooCommerce stores publish products through the public Store API,
 * /wp-json/wc/store/v1/products, 100 per page. Subclasses set $baseUrl and
 * turn each product into rows.
 */
abstract class WooCommerce extends Source
{
    protected string $baseUrl;

    /** @return list<CatalogRow> */
    abstract protected function rowsFor(array $product): array;

    public function type(): SourceType
    {
        return SourceType::Woocommerce;
    }

    public function rows(): array
    {
        $rows = [];
        foreach ($this->products() as $product) {
            array_push($rows, ...$this->rowsFor($product));
        }

        return $rows;
    }

    /** @return list<array> */
    protected function products(): array
    {
        $url = rtrim($this->baseUrl, '/').'/wp-json/wc/store/v1/products';
        $products = [];
        for ($page = 1; $page <= 20; $page++) {
            $response = $this->http->get($url, ['per_page' => 100, 'page' => $page]);
            array_push($products, ...($response->json() ?? []));
            if ($page >= (int) $response->header('X-WP-TotalPages')) {
                break;
            }
        }

        return $products;
    }

    /** Product name without HTML entities ("Oak, White &#8211; 1-0" => "Oak, White – 1-0"). */
    protected function name(array $product): string
    {
        return Text::plain($product['name']);
    }

    protected function price(array $product): ?string
    {
        $prices = $product['prices'] ?? null;

        return $prices && $prices['price'] !== '' ? Text::money($prices['price'], $prices['currency_minor_unit']) : null;
    }

    /** @return list<string> */
    protected function categories(array $product): array
    {
        return array_map(fn ($c) => Text::plain($c['name']), $product['categories'] ?? []);
    }
}
