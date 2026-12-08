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
 * Oklahoma Forestry Services seedling store (WooCommerce on ag.ok.gov).
 * robots.txt disallows any address with "?" (and asks for 3 s between
 * requests), so the Store API can't be paged: this reads the /shop/ page,
 * which lists every product with its Latin name, stock status and order
 * step ("sold in 50s"), then each plant's page for its price per seedling.
 * Conservation packages (mixes) and books are left out.
 */
class Oklahoma extends Source
{
    private const SHOP = 'https://ag.ok.gov/shop/';

    private const SKIP_CATEGORIES = ['conservation-packages', 'resources'];

    /** Latin names the store gets wrong. */
    private const LATIN = [
        // Listed as Quercus lyrata (overcup oak) as of 2026-12.
        'Oak, Chinkapin hardwood containers' => 'Quercus muehlenbergii',
    ];

    public function type(): SourceType
    {
        return SourceType::Html;
    }

    public function rows(): array
    {
        $shop = $this->http->html(self::SHOP);
        $rows = [];
        foreach ($shop->querySelectorAll('li.product') as $item) {
            $classes = explode(' ', $item->getAttribute('class'));
            $categories = array_map(fn ($c) => substr($c, 12), array_filter($classes, fn ($c) => str_starts_with($c, 'product_cat-')));
            if (array_intersect($categories, self::SKIP_CATEGORIES)) {
                continue;
            }
            $link = $item->querySelector('a.woocommerce-LoopProduct-link');
            $name = Text::plain($item->querySelector('.woocommerce-loop-product__title')?->textContent);
            if (! $link || $name === '') {
                continue;
            }
            $url = $link->getAttribute('href');
            $step = (int) $item->querySelector('input.qty')?->getAttribute('step');

            $rows[] = new CatalogRow(
                rawName: $name,
                stockType: preg_match('/container/', implode(' ', $categories)) ? StockType::Container : StockType::Bareroot,
                scientificName: self::LATIN[$name] ?? (Text::plain($item->querySelector('.odaff-scientific-name')?->textContent) ?: null),
                bundleSize: $step > 1 ? $step : null,
                price: $this->price($url),
                priceUnit: PriceUnit::Each,
                inStock: in_array('instock', $classes, true),
                sourceUrl: $url,
            );
        }
        if (! $rows) {
            throw new FetchException('Found no plants on the shop page. The store layout may have changed.');
        }

        return $rows;
    }

    private function price(string $url): ?string
    {
        $amount = $this->http->html($url)->querySelector('.summary p.price .woocommerce-Price-amount')?->textContent;
        $amount = $amount === null ? '' : preg_replace('/[^\d.]/', '', $amount);

        return $amount === '' ? null : Text::money($amount);
    }
}
