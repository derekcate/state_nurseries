<?php

namespace App\Catalog\Platforms;

use App\Catalog\CatalogRow;
use App\Catalog\Source;
use App\Enums\SourceType;

/**
 * Shopify stores publish every product at /products.json, 250 per page.
 * Subclasses set $baseUrl and turn each product into rows.
 */
abstract class Shopify extends Source
{
    protected string $baseUrl;

    /** @return list<CatalogRow> */
    abstract protected function rowsFor(array $product): array;

    public function type(): SourceType
    {
        return SourceType::Shopify;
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
        $products = [];
        for ($page = 1; $page <= 20; $page++) {
            $batch = $this->http->json($this->url('products.json'), ['limit' => 250, 'page' => $page])['products'] ?? [];
            array_push($products, ...$batch);
            if (count($batch) < 250) {
                break;
            }
        }

        return $products;
    }

    protected function productUrl(array $product): string
    {
        return $this->url('products/'.$product['handle']);
    }

    protected function url(string $path): string
    {
        return rtrim($this->baseUrl, '/').'/'.$path;
    }
}
